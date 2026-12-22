<?php

namespace Tests\Feature;

use App\Services\Cuti\SumberKuotaCuti;
use App\Services\Presensi\RekapPegawai;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\DataPresensi;
use Tests\TestCase;

/** Rekap, CSV, dan API integrasi Keuangan/BI (PLAN 7.3): G20. */
class RekapIntegrasiTest extends TestCase
{
    use DataPresensi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanPresensi('2026-12-07 06:30:00');
        $guru = $this->pegawai(7);
        $this->masukSebagai($guru)->postJson('/api/v1/presensi', ['sesi_presensi_id' => $this->sesi('Datang SMP')->id, ...$this->titikDi('GDG-SMP')])->assertCreated();
        $this->travelTo(CarbonImmutable::parse('2026-12-07 18:00:00'));
    }

    public function test_g20_api_integrasi_menolak_tanpa_token_dan_angka_sama_dengan_rekap_web(): void
    {
        $url = '/api/v1/integrasi/kehadiran-pegawai?dari=2026-12-07&sampai=2026-12-07&unit=SMP';
        $this->getJson($url)->assertUnauthorized();
        $this->getJson($url, ['Authorization' => 'Bearer salah'])->assertUnauthorized();

        $respons = $this->getJson($url, ['Authorization' => 'Bearer token-keuangan-uji'])->assertOk();
        $this->getJson($url, ['Authorization' => 'Bearer token-bi-uji'])->assertOk();

        $baris = collect($respons->json('data'))->firstWhere('master_karyawan_id', 7);
        $this->assertSame('SMP', $baris['unit']);
        $this->assertSame(['tanggal' => '2026-12-07', 'unit' => 'SMP', 'status_datang' => 'tepat_waktu', 'status_pulang' => 'alpa', 'sumber' => 'gps'],
            array_intersect_key($baris['harian'][0], array_flip(['tanggal', 'unit', 'status_datang', 'status_pulang', 'sumber'])));

        $web = collect(app(RekapPegawai::class)->data($this->admin(), CarbonImmutable::parse('2026-12-07'), CarbonImmutable::parse('2026-12-07'))['baris'])
            ->firstWhere('user.id', $this->pegawai(7)->id);
        foreach (['hari_wajib', 'hadir', 'terlambat', 'menit_terlambat', 'alpa', 'pulang_tidak_tercatat'] as $k) {
            $this->assertSame($web['ringkasan'][$k], $baris['ringkasan'][$k], $k);
        }

        $kuota = collect(app(SumberKuotaCuti::class)->ringkasan($this->pegawai(7)))->firstWhere('kode', 'tahunan');
        $this->assertSame($kuota['sisa'], $baris['cuti_tahunan']['sisa']);
        $this->assertSame(1, $baris['ringkasan']['pulang_tidak_tercatat']);
    }

    public function test_rentang_terlalu_panjang_ditolak(): void
    {
        $this->getJson('/api/v1/integrasi/kehadiran-pegawai?dari=2026-10-01&sampai=2026-12-07', ['Authorization' => 'Bearer token-keuangan-uji'])
            ->assertStatus(422);
    }

    public function test_csv_rekap_dan_kuota_cuti_bisa_diunduh_sesuai_cakupan(): void
    {
        $admin = $this->admin();
        $csv = $this->actingAs($admin)->get('/rekap/ekspor?dari=2026-12-07&sampai=2026-12-07')->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('"Nomor induk";Nama;Unit', $csv);
        // NIP 18 digit ditulis ="…" supaya Excel tidak membulatkannya.
        $this->assertStringContainsString('"=""'.$this->pegawai(7)->nomor_induk.'""";"Nur Hidayah, S.Pd."', $csv);
        $this->assertStringContainsString('Nur Hidayah', $csv);

        $harian = $this->actingAs($admin)->get('/rekap/ekspor?jenis=harian&dari=2026-12-07&sampai=2026-12-07')->assertOk()->streamedContent();
        $this->assertStringContainsString('Tepat waktu', $harian);

        // Kepala SD hanya mendapat pegawai SD.
        $sd = $this->actingAs($this->pegawai(1))->get('/rekap/ekspor?dari=2026-12-07&sampai=2026-12-07')->assertOk()->streamedContent();
        $this->assertStringNotContainsString('Nur Hidayah', $sd);
        $this->assertStringContainsString('Nur Aini', $sd);

        $this->actingAs($admin)->get('/kuota-cuti/ekspor')->assertOk();
        $this->actingAs($this->pegawai(2))->get('/rekap/ekspor')->assertForbidden();
    }
}
