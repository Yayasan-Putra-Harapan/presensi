<?php

namespace Tests\Feature;

use App\Models\HariLibur;
use App\Models\IzinPegawai;
use App\Models\JenisCuti;
use App\Models\PenyesuaianKuotaCuti;
use App\Models\PenyetujuUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Cuti\HitungHariCuti;
use App\Services\Cuti\SumberKuotaCuti;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\DataPresensi;
use Tests\TestCase;

/** Jenis & kuota cuti (PLAN 5.6, modul sementara): G24–G28. */
class CutiTest extends TestCase
{
    use DataPresensi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanPresensi('2026-12-07 08:00:00'); // Senin
    }

    private function jenis(string $kode): JenisCuti
    {
        return JenisCuti::query()->where('kode', $kode)->firstOrFail();
    }

    private function ajukanCuti(User $u, string $mulai, string $selesai, string $kode = 'tahunan'): TestResponse
    {
        return $this->masukSebagai($u)->postJson('/api/v1/izin', [
            'jenis' => 'cuti', 'jenis_cuti_id' => $this->jenis($kode)->id,
            'tanggal_mulai' => $mulai, 'tanggal_selesai' => $selesai, 'alasan' => 'Keperluan keluarga',
        ]);
    }

    /** @return array<string, mixed> */
    private function kuota(User $u, string $kode = 'tahunan'): array
    {
        return collect(app(SumberKuotaCuti::class)->ringkasan($u))->firstWhere('kode', $kode) ?? [];
    }

    public function test_g24_sisa_tidak_cukup_ditolak_dan_pengajuan_menunggu_ikut_mengurangi(): void
    {
        $guru = $this->pegawai(7); // SMP: Sen–Sab hari kerja
        PenyesuaianKuotaCuti::query()->create(['user_id' => $guru->id, 'jenis_cuti_id' => $this->jenis('tahunan')->id, 'periode' => 2026, 'jumlah' => -10, 'alasan' => 'Uji']);

        $this->ajukanCuti($guru, '2026-12-08', '2026-12-10')
            ->assertUnprocessable()
            ->assertJsonPath('message', fn (string $m) => str_starts_with($m, 'Sisa cuti tahunan Anda 2 hari, pengajuan ini 3 hari kerja.'));

        $this->ajukanCuti($guru, '2026-12-08', '2026-12-08')->assertCreated();
        $this->assertSame(['terpakai' => 0, 'menunggu' => 1, 'sisa' => 1], array_intersect_key($this->kuota($guru), array_flip(['terpakai', 'menunggu', 'sisa'])));
        $this->ajukanCuti($guru, '2026-12-10', '2026-12-11')->assertUnprocessable();
    }

    public function test_g25_hari_kerja_melewati_akhir_pekan_dan_libur_unit_kalender_untuk_melahirkan(): void
    {
        $guru = $this->pegawai(16); // PG: Sen–Jum
        $libur = HariLibur::query()->create(['mulai' => '2026-12-14', 'selesai' => '2026-12-14', 'keterangan' => 'Libur PG']);
        $libur->unit()->sync([Unit::query()->where('kode', 'PG')->value('id')]);

        $hitung = app(HitungHariCuti::class);
        // Jumat 11 – Rabu 16: Sabtu & Minggu bukan hari kerja PG, Senin libur PG → Jumat, Selasa, Rabu.
        $this->assertSame(['2026' => 3], $hitung->rincian($guru, $this->jenis('tahunan'), CarbonImmutable::parse('2026-12-11'), CarbonImmutable::parse('2026-12-16')));
        $this->assertSame(['2026' => 6], $hitung->rincian($guru, $this->jenis('melahirkan'), CarbonImmutable::parse('2026-12-11'), CarbonImmutable::parse('2026-12-16')));
        // Melewati batas periode: dihitung ke periode masing-masing.
        $this->assertSame(['2026' => 2, '2027' => 2], $hitung->rincian($guru, $this->jenis('melahirkan'), CarbonImmutable::parse('2026-12-30'), CarbonImmutable::parse('2027-01-02')));

        $this->ajukanCuti($guru, '2026-12-11', '2026-12-16', 'melahirkan')->assertUnprocessable(); // bukti wajib
        $this->assertSame(12, $this->kuota($guru)['sisa']); // cuti melahirkan tidak memotong kuota tahunan
    }

    public function test_g26_masa_kerja_kurang_dan_status_tidak_berhak(): void
    {
        $baru = $this->pegawai(3); // masuk 2 Maret 2026
        $tahunan = collect(app(SumberKuotaCuti::class)->jenisUntuk($baru))->firstWhere('kode', 'tahunan');
        $this->assertFalse($tahunan['berhak']);
        $this->assertStringContainsString('2 Maret 2027', (string) $tahunan['alasan']);
        $this->ajukanCuti($baru, '2026-12-08', '2026-12-08')->assertUnprocessable()->assertJsonPath('message', fn (string $m) => str_contains($m, 'masa kerja 12 bulan'));

        $honorer = $this->pegawai(13);
        $this->assertNotContains('tahunan', array_column(app(SumberKuotaCuti::class)->jenisUntuk($honorer), 'kode'));
        $this->ajukanCuti($honorer, '2026-12-08', '2026-12-08')->assertUnprocessable();
    }

    public function test_g27_dua_persetujuan_yang_melebihi_sisa_hanya_satu_yang_lolos(): void
    {
        $guru = $this->pegawai(7);
        $tahunan = $this->jenis('tahunan');
        PenyetujuUnit::query()->create(['unit_id' => Unit::query()->where('kode', 'SMP')->value('id'), 'user_id' => $this->pegawai(8)->id]);
        PenyesuaianKuotaCuti::query()->create(['user_id' => $guru->id, 'jenis_cuti_id' => $tahunan->id, 'periode' => 2026, 'jumlah' => -8, 'alasan' => 'Uji']);

        $buat = fn (string $mulai, string $selesai, int $hari) => IzinPegawai::query()->create([
            'user_id' => $guru->id, 'jenis' => 'cuti', 'jenis_cuti_id' => $tahunan->id, 'mulai' => $mulai, 'selesai' => $selesai,
            'jumlah_hari' => $hari, 'rincian_hari' => ['2026' => $hari], 'alasan' => 'Uji', 'status' => 'diajukan',
        ]);
        $a = $buat('2026-12-08', '2026-12-11', 3);
        $b = $buat('2026-12-14', '2026-12-16', 2);

        $this->masukSebagai($this->pegawai(8))->patchJson("/api/v1/izin/{$a->id}/setujui")->assertOk();
        $this->masukSebagai($this->jadikanSdm($this->pegawai(14)))->patchJson("/api/v1/izin/{$b->id}/setujui")
            ->assertUnprocessable()->assertJsonPath('message', fn (string $m) => str_contains($m, 'Sisa cuti tahunan Anda 1 hari'));

        $this->assertSame('diajukan', $b->refresh()->status->value);
        $this->assertSame(['terpakai' => 3, 'menunggu' => 2], array_intersect_key($this->kuota($guru), array_flip(['terpakai', 'menunggu'])));
    }

    public function test_g28_penyesuaian_persingkat_dan_ekspor(): void
    {
        $guru = $this->pegawai(7);
        $sdm = $this->jadikanSdm($this->pegawai(14));
        $tahunan = $this->jenis('tahunan');

        $this->actingAs($sdm)->post('/kuota-cuti/penyesuaian', [
            'user_id' => $guru->id, 'jenis_cuti_id' => $tahunan->id, 'periode' => 2026, 'jumlah' => 3, 'alasan' => 'Sisa tahun lalu dibawa',
        ])->assertSessionHasNoErrors();
        $this->assertSame(15, $this->kuota($guru)['jatah']);

        $id = $this->ajukanCuti($guru, '2026-12-08', '2026-12-12')->assertCreated()->assertJsonPath('data.jumlah_hari', 5)->json('data.id');
        $this->masukSebagai($sdm)->patchJson("/api/v1/izin/{$id}/setujui")->assertOk();
        $this->assertSame(10, $this->kuota($guru)['sisa']);

        $this->actingAs($sdm)->patch("/izin/{$id}/persingkat", ['tanggal_selesai' => '2026-12-10'])->assertSessionHasNoErrors();
        $this->assertSame(3, IzinPegawai::query()->findOrFail($id)->jumlah_hari);
        $this->assertSame(12, $this->kuota($guru)['sisa']);

        // Pegawai biasa tidak bisa menyesuaikan kuota.
        $this->actingAs($guru)->postJson('/kuota-cuti/penyesuaian', ['user_id' => $guru->id, 'jenis_cuti_id' => $tahunan->id, 'periode' => 2026, 'jumlah' => 5, 'alasan' => 'Curang'])->assertForbidden();

        $berkas = storage_path('framework/testing/cuti-ekspor.json');
        $this->artisan('cuti:ekspor', ['--berkas' => $berkas])->assertSuccessful();
        $isi = json_decode(File::get($berkas), true);
        File::delete($berkas);
        $this->assertSame($guru->master_karyawan_id, $isi['cuti_disetujui'][0]['master_karyawan_id']);
        $this->assertSame(3, $isi['cuti_disetujui'][0]['jumlah_hari']);
        $this->assertSame($guru->master_karyawan_id, $isi['penyesuaian'][0]['master_karyawan_id']);
    }

    public function test_tutup_periode_membawa_sisa_sesuai_batas(): void
    {
        config(['presensi.cuti.bawa_sisa_maks' => 4]);
        $this->artisan('cuti:tutup-periode', ['periode' => 2026])->assertSuccessful();
        $this->artisan('cuti:tutup-periode', ['periode' => 2026])->assertSuccessful(); // aman diulang

        $guru = $this->pegawai(7);
        $this->assertSame(16, collect(app(SumberKuotaCuti::class)->ringkasan($guru, 2027))->firstWhere('kode', 'tahunan')['jatah']);
    }
}
