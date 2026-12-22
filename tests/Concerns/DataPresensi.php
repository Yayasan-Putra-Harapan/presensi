<?php

namespace Tests\Concerns;

use App\Enums\Role;
use App\Models\Gedung;
use App\Models\SesiPresensi;
use App\Models\User;
use App\Services\MasterData\Sinkronisasi;
use Carbon\CarbonImmutable;
use Database\Seeders\JamKerjaDemoSeeder;
use Database\Seeders\JenisCutiSeeder;

/**
 * Data uji bersama: Master Data tiruan dari fixture → sinkronisasi → jam kerja & jenis cuti contoh
 * (PLAN 5.1 & 5.6). Hari uji bawaan: Senin 7 Desember 2026.
 *
 * Pegawai fixture (master_karyawan_id): 1 Bambang (kepala SD), 2 Nur Aini (guru SD), 3 Dewi (guru SD,
 * masuk Maret 2026), 4 Agus (staf SD), 6 Hendro (kepala SMP), 7 Nur Hidayah (guru SMP), 8 Ahmad Fadli
 * (guru SMP), 9 Rudi (staf SMP), 10 Yuni ([staf, guru] SMP), 11 Tri (kepala SMA), 12 Hendra (guru SMA),
 * 13 Lina (guru SMA honorer), 14 Sri (staf SMA), 23 ketua yayasan (unit SD), 24 Budi (staf SMA honorer).
 */
trait DataPresensi
{
    use TiruMasterData;

    protected function siapkanPresensi(string $waktu = '2026-12-07 06:30:00', bool $jamKerja = true): void
    {
        $this->travelTo(CarbonImmutable::parse($waktu));
        $this->tiruMasterDariFixture();
        $this->sinkron();

        if ($jamKerja) {
            $this->seed([JamKerjaDemoSeeder::class, JenisCutiSeeder::class]);
        }
    }

    protected function sinkron(): void
    {
        app(Sinkronisasi::class)->jalankan(Sinkronisasi::BAGIAN, 'perintah');
    }

    protected function pegawai(int $masterKaryawanId): User
    {
        return User::query()->where('master_karyawan_id', $masterKaryawanId)->firstOrFail();
    }

    protected function admin(): User
    {
        return User::factory()->admin()->create();
    }

    protected function jadikanSdm(User $u): User
    {
        $u->forceFill(['role' => Role::Sdm])->save();

        return $u->refresh();
    }

    protected function sesi(string $nama): SesiPresensi
    {
        return SesiPresensi::query()->where('nama', $nama)->firstOrFail();
    }

    /**
     * Titik tengah area gedung (di dalam poligon).
     *
     * @return array{latitude: float, longitude: float}
     */
    protected function titikDi(string $kodeGedung): array
    {
        $poligon = Gedung::query()->where('kode', $kodeGedung)->firstOrFail()->poligon ?? [];

        return [
            'latitude' => array_sum(array_column($poligon, 0)) / max(1, count($poligon)),
            'longitude' => array_sum(array_column($poligon, 1)) / max(1, count($poligon)),
        ];
    }
}
