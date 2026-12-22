<?php

namespace App\Services\Persetujuan;

use App\Exceptions\AksiDitolak;
use App\Models\PenyetujuUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\MasterData\PemetaanPegawai;
use App\Support\Hasil;

/**
 * MODUL SEMENTARA, lihat PLAN 5.5 & 7.5. Penunjukan penyetuju per unit (Pengaturan → Penyetuju),
 * oleh admin atau sdm. Penyetuju harus pegawai aktif dari Master Data; satu orang boleh menjadi
 * penyetuju beberapa unit.
 */
final class LayananPenyetuju
{
    /**
     * Setiap unit aktif beserta penyetujunya, dan kepala sekolah yang menjadi penyetuju bawaan.
     *
     * @return list<array<string, mixed>>
     */
    public function perUnit(): array
    {
        $penunjukan = PenyetujuUnit::query()->with('user:id,name,nomor_induk,unit_id,is_active')->get()->groupBy('unit_id');
        $kepala = User::query()->aktif()->pegawai()
            ->whereJsonContains('peran_master', PemetaanPegawai::PERAN_KEPALA_SEKOLAH)
            ->orderBy('name')->get(['id', 'name', 'unit_id'])->groupBy('unit_id');

        $hasil = [];
        foreach (Unit::query()->aktif()->urut()->get() as $unit) {
            $ditunjuk = $penunjukan->get($unit->id, collect());
            $hasil[] = [
                'unit' => ['id' => $unit->id, 'kode' => $unit->kode, 'nama' => $unit->nama],
                'penyetuju' => $ditunjuk->map(fn (PenyetujuUnit $p) => [
                    'id' => $p->id,
                    'user_id' => $p->user_id,
                    'name' => $p->user->name,
                    'nomor_induk' => $p->user->nomor_induk,
                    'is_active' => $p->user->is_active,
                    'keterangan' => $p->keterangan,
                ])->values()->all(),
                'kepala_sekolah' => $kepala->get($unit->id, collect())->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values()->all(),
                // Unit tanpa penyetuju aktif memakai kepala sekolah (bila ada), lalu sdm & pimpinan.
                'memakai_bawaan' => $ditunjuk->filter(fn (PenyetujuUnit $p) => $p->user->is_active)->isEmpty(),
            ];
        }

        return $hasil;
    }

    /**
     * @param  array<string, mixed>  $data  hasil PenyetujuUnitRequest (unit_id, user_id, keterangan)
     * @return Hasil<PenyetujuUnit>
     */
    public function tunjuk(array $data): Hasil
    {
        $unit = Unit::query()->findOrFail(is_numeric($data['unit_id'] ?? null) ? (int) $data['unit_id'] : 0);
        $user = User::query()->findOrFail(is_numeric($data['user_id'] ?? null) ? (int) $data['user_id'] : 0);

        if (! $user->dariMaster() || ! $user->is_active) {
            throw new AksiDitolak('Penyetuju harus pegawai aktif dari Master Data.', 422);
        }

        $ada = PenyetujuUnit::query()->where('unit_id', $unit->id)->where('user_id', $user->id)->first();
        if ($ada !== null) {
            throw new AksiDitolak("{$user->name} sudah menjadi penyetuju {$unit->kode}.", 422);
        }

        $keterangan = is_string($data['keterangan'] ?? null) && trim($data['keterangan']) !== '' ? trim($data['keterangan']) : null;
        $p = PenyetujuUnit::query()->create(['unit_id' => $unit->id, 'user_id' => $user->id, 'keterangan' => $keterangan]);

        return new Hasil("{$user->name} ditunjuk sebagai penyetuju {$unit->kode}. Pengajuan yang menunggu otomatis pindah ke penyetuju ini.", $p);
    }

    /** @return Hasil<null> */
    public function cabut(PenyetujuUnit $penunjukan): Hasil
    {
        $penunjukan->loadMissing(['user', 'unit']);
        $penunjukan->delete();

        return new Hasil("{$penunjukan->user->name} tidak lagi menjadi penyetuju {$penunjukan->unit->kode}.");
    }

    /**
     * Ekspor penunjukan untuk dipindah ke aplikasi lain (PLAN 7.5), dikunci dengan ID Master Data.
     *
     * @return list<array<string, mixed>>
     */
    public function ekspor(): array
    {
        return array_values(PenyetujuUnit::query()->with(['unit', 'user'])->orderBy('unit_id')->get()
            ->map(fn (PenyetujuUnit $p) => [
                'master_unit_id' => $p->unit->master_unit_id,
                'kode_unit' => $p->unit->kode,
                'master_karyawan_id' => $p->user->master_karyawan_id,
                'nama' => $p->user->name,
                'keterangan' => $p->keterangan,
            ])->all());
    }
}
