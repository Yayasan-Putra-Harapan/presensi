<?php

namespace Tests\Feature;

use App\Enums\Kehadiran;
use App\Exceptions\AksiDitolak;
use App\Models\Presensi;
use App\Services\Presensi\LayananPresensi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Exceptions;
use Tests\Concerns\DataPresensi;
use Tests\TestCase;

/** Presensi datang/pulang (PLAN 4.4): G01–G03, G12, aturan jendela, akurasi, toleransi. */
class PresensiTest extends TestCase
{
    use DataPresensi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanPresensi('2026-12-07 06:30:00'); // Senin
    }

    /** @return array<string, mixed> */
    private function kirim(string $sesi, string $gedung, array $tambahan = []): array
    {
        return ['sesi_presensi_id' => $this->sesi($sesi)->id, ...$this->titikDi($gedung), 'akurasi' => 8, ...$tambahan];
    }

    public function test_g01_guru_sd_presensi_datang_di_gedung_sd_tepat_waktu(): void
    {
        $guru = $this->pegawai(2);

        $this->masukSebagai($guru)->postJson('/api/v1/presensi', $this->kirim('Datang SD', 'GDG-SD-A'))
            ->assertCreated()
            ->assertJsonPath('data.status', 'tepat_waktu')
            ->assertJsonPath('data.jenis', 'datang');

        $this->assertDatabaseHas('presensi', ['user_id' => $guru->id, 'status' => 'tepat_waktu']);
    }

    public function test_karyawan_presensi_lewat_web_mendapat_toast(): void
    {
        $karyawan = $this->pegawai(4); // staf SD

        $this->actingAs($karyawan)->post('/presensi', $this->kirim('Datang SD', 'GDG-SD-A'))
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(1, Presensi::query()->where('user_id', $karyawan->id)->count());
    }

    public function test_g02_guru_sd_memilih_sesi_smp_ditolak_bukan_untuk_anda(): void
    {
        $this->masukSebagai($this->pegawai(2))->postJson('/api/v1/presensi', $this->kirim('Datang SMP', 'GDG-SMP'))
            ->assertForbidden()
            ->assertJsonPath('message', 'Sesi Datang SMP bukan untuk Anda.');
    }

    public function test_g03_guru_sma_di_gedung_smp_ditolak_di_luar_area_dengan_perkiraan_jarak(): void
    {
        $this->masukSebagai($this->pegawai(12))->postJson('/api/v1/presensi', $this->kirim('Datang SMA', 'GDG-SMP'))
            ->assertUnprocessable()
            ->assertJson(fn ($json) => $json->where('message', fn (string $m) => str_contains($m, 'di luar area presensi') && str_contains($m, 'Posisi Anda sekitar'))->etc());

        $this->assertSame(0, Presensi::query()->count());
    }

    public function test_penolakan_aturan_bisnis_tidak_masuk_log_galat(): void
    {
        Exceptions::fake();

        $this->masukSebagai($this->pegawai(12))->postJson('/api/v1/presensi', $this->kirim('Datang SMA', 'GDG-SMP'))
            ->assertUnprocessable();

        Exceptions::assertNotReported(AksiDitolak::class);
    }

    public function test_g12_menit_terlambat_dihitung_dari_batas_sampai_pukul(): void
    {
        $this->travelTo(now()->setTime(6, 45, 59));
        $this->masukSebagai($this->pegawai(2))->postJson('/api/v1/presensi', $this->kirim('Datang SD', 'GDG-SD-A'))
            ->assertJsonPath('data.status', 'tepat_waktu');

        $this->travelTo(now()->setTime(6, 47, 10));
        $this->masukSebagai($this->pegawai(3))->postJson('/api/v1/presensi', $this->kirim('Datang SD', 'GDG-SD-A'))
            ->assertJsonPath('data.status', 'terlambat')
            ->assertJsonPath('message', fn (string $m) => str_contains($m, 'Terlambat 2 menit'));

        $kartu = app(LayananPresensi::class)->hariIni($this->pegawai(3))['kartu'][0];
        $this->assertSame(Kehadiran::Terlambat->value, $kartu['status']);
        $this->assertSame(2, $kartu['menit_terlambat']);
    }

    public function test_presensi_ganda_dan_di_luar_jendela_ditolak(): void
    {
        $guru = $this->pegawai(2);
        $this->masukSebagai($guru)->postJson('/api/v1/presensi', $this->kirim('Datang SD', 'GDG-SD-A'))->assertCreated();
        $this->masukSebagai($guru)->postJson('/api/v1/presensi', $this->kirim('Datang SD', 'GDG-SD-A'))->assertStatus(409);

        $this->travelTo(now()->setTime(7, 30, 0));
        $this->masukSebagai($this->pegawai(3))->postJson('/api/v1/presensi', $this->kirim('Datang SD', 'GDG-SD-A'))
            ->assertUnprocessable()
            ->assertJsonPath('message', fn (string $m) => str_contains($m, 'sudah ditutup'));

        $this->masukSebagai($guru)->postJson('/api/v1/presensi', $this->kirim('Pulang SD', 'GDG-SD-A'))
            ->assertUnprocessable()
            ->assertJsonPath('message', fn (string $m) => str_contains($m, '13.30–16.30'));
    }

    public function test_akurasi_gps_di_atas_batas_ditolak(): void
    {
        config(['presensi.akurasi_maks_meter' => 50]);

        $this->masukSebagai($this->pegawai(2))->postJson('/api/v1/presensi', $this->kirim('Datang SD', 'GDG-SD-A', ['akurasi' => 120]))
            ->assertUnprocessable()
            ->assertJsonPath('message', fn (string $m) => str_contains($m, 'Akurasi GPS ±120 m'));
    }

    public function test_toleransi_meter_menerima_titik_sedikit_di_luar_poligon(): void
    {
        $guru = $this->pegawai(2);
        // GDG-SD-A: lat -7.4238 s.d. -7.4243 → titik ±11 m di utara batas.
        $titik = ['latitude' => -7.4237, 'longitude' => 109.2300];

        $this->masukSebagai($guru)->postJson('/api/v1/presensi', ['sesi_presensi_id' => $this->sesi('Datang SD')->id, ...$titik])->assertUnprocessable();

        config(['presensi.toleransi_meter' => 20]);
        $this->masukSebagai($guru)->postJson('/api/v1/presensi', ['sesi_presensi_id' => $this->sesi('Datang SD')->id, ...$titik])->assertCreated();
    }

    public function test_hari_ini_dan_riwayat_untuk_kartu_datang_pulang(): void
    {
        $guru = $this->pegawai(7);
        $this->masukSebagai($guru)->postJson('/api/v1/presensi', $this->kirim('Datang SMP', 'GDG-SMP'))->assertCreated();

        $this->masukSebagai($guru)->getJson('/api/v1/presensi/hari-ini')
            ->assertOk()
            ->assertJsonPath('data.unit.kode', 'SMP')
            ->assertJsonPath('data.kartu.0.jenis', 'datang')
            ->assertJsonPath('data.kartu.0.status', 'tepat_waktu')
            ->assertJsonPath('data.kartu.1.jenis', 'pulang')
            ->assertJsonPath('data.kartu.1.keadaan', 'belum_dibuka');

        $this->masukSebagai($guru)->getJson('/api/v1/presensi/riwayat')
            ->assertOk()
            ->assertJsonPath('data.hari.0.datang.status', 'tepat_waktu')
            ->assertJsonPath('data.hari.0.pulang.status', 'belum');
    }

    public function test_g18_wajib_presensi_dimatikan_menu_presensi_hilang(): void
    {
        $guru = $this->pegawai(2);
        $guru->forceFill(['wajib_presensi' => false])->save();

        $this->actingAs($guru)->get('/presensi')->assertForbidden();
        $this->masukSebagai($guru)->postJson('/api/v1/presensi', $this->kirim('Datang SD', 'GDG-SD-A'))->assertForbidden();
    }
}
