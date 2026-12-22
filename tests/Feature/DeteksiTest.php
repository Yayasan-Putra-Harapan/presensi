<?php

namespace Tests\Feature;

use App\Enums\HasilTinjauan;
use App\Enums\Kehadiran;
use App\Enums\LabelDeteksi;
use App\Enums\StatusSinkronisasi;
use App\Models\DeteksiAnomali;
use App\Models\Gedung;
use App\Models\IndikasiTitipAbsen;
use App\Models\Presensi;
use App\Models\RiwayatDeteksi;
use App\Models\User;
use App\Services\Deteksi\DeteksiMingguan;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\DataPresensi;
use Tests\Concerns\TiruLayananMl;
use Tests\TestCase;

/**
 * Deteksi anomali mingguan (sprint ML): batch ke ml-service (D01, D02, D04, D05), titip absen (D03),
 * tinjauan & hak akses (R01–R03), ekspor dataset riil. ml-service ditiru (TiruLayananMl).
 */
class DeteksiTest extends TestCase
{
    use DataPresensi, RefreshDatabase, TiruLayananMl;

    private const SENIN = '2026-11-30';

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanPresensi('2026-12-07 06:30:00'); // Senin; minggu lalu = 30 Nov – 6 Des
        $this->tiruLayananMl();
    }

    /**
     * Presensi Datang & Pulang SD selama hari kerja minggu lalu.
     *
     * @param  callable(int): array{0: float, 1: float}  $titik  indeks presensi → [lat, lng]
     */
    private function presensiSeminggu(User $u, callable $titik, int $hari = 6, string $jamDatang = '06:40:00'): void
    {
        $i = 0;
        $gedung = Gedung::query()->where('kode', 'GDG-SD-A')->firstOrFail();
        for ($d = 0; $d < $hari; $d++) {
            $tanggal = CarbonImmutable::parse(self::SENIN)->addDays($d);
            foreach (['Datang SD' => $jamDatang, 'Pulang SD' => '14:10:00'] as $sesi => $jam) {
                [$lat, $lng] = $titik($i++);
                $this->presensi($u, $sesi, $tanggal->format('Y-m-d')." {$jam}", $lat, $lng, $gedung);
            }
        }
    }

    private function presensi(User $u, string $sesi, string $waktu, float $lat, float $lng, ?Gedung $gedung = null): Presensi
    {
        $gedung ??= Gedung::query()->where('kode', 'GDG-SD-A')->firstOrFail();

        return Presensi::query()->create([
            'user_id' => $u->id,
            'sesi_presensi_id' => $this->sesi($sesi)->id,
            'gedung_id' => $gedung->id,
            'tanggal' => substr($waktu, 0, 10),
            'waktu' => $waktu,
            'latitude' => $lat,
            'longitude' => $lng,
            'akurasi' => 8,
            'status' => Kehadiran::TepatWaktu,
        ]);
    }

    /** @return array{0: float, 1: float} */
    private function tengahSd(): array
    {
        $t = $this->titikDi('GDG-SD-A');

        return [$t['latitude'], $t['longitude']];
    }

    /** Tiga pegawai SD: Agus pakai fake GPS (titik tetap), Nur Aini GPS asli (bergetar), Dewi hanya 2 presensi. */
    private function mingguContoh(): void
    {
        [$lat, $lng] = $this->tengahSd();
        $this->presensiSeminggu($this->pegawai(4), fn () => [$lat, $lng]);
        $this->presensiSeminggu($this->pegawai(2), fn (int $i) => [$lat + (($i * 7) % 11 - 5) * 0.00001, $lng + (($i * 5) % 9 - 4) * 0.00001], jamDatang: '06:20:00');
        $this->presensiSeminggu($this->pegawai(3), fn (int $i) => [$lat + $i * 0.00002, $lng], hari: 1, jamDatang: '06:05:00');
    }

    public function test_d01_batch_menyimpan_skor_dan_label_per_pegawai_minggu(): void
    {
        $this->mingguContoh();

        $this->artisan('presensi:deteksi-mingguan')->assertSuccessful();

        // Laravel yang menentukan minggu (minggu lalu) dan mengirim semua presensi di rentang itu.
        $this->assertCount(1, $this->permintaanMl);
        $this->assertSame(self::SENIN, $this->permintaanMl[0]['minggu_mulai']);
        $this->assertSame(3, $this->permintaanMl[0]['min_presensi']);
        $this->assertCount(26, $this->permintaanMl[0]['presensi']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}$/', $this->permintaanMl[0]['presensi'][0]['waktu']);

        $hasil = DeteksiAnomali::query()->get()->keyBy('user_id');
        $this->assertSame(LabelDeteksi::Anomali, $hasil[$this->pegawai(4)->id]->label);
        $this->assertSame(-3.0, $hasil[$this->pegawai(4)->id]->f_lat);
        $this->assertSame(0.614, $hasil[$this->pegawai(4)->id]->ambang);
        $this->assertTrue($hasil[$this->pegawai(4)->id]->perlu_ditinjau);
        $this->assertSame(LabelDeteksi::Normal, $hasil[$this->pegawai(2)->id]->label);

        // D05: kurang dari 3 presensi tidak dinilai (variansi satu-dua titik tidak bermakna).
        $kurang = $hasil[$this->pegawai(3)->id];
        $this->assertSame(LabelDeteksi::DataKurang, $kurang->label);
        $this->assertNull($kurang->skor);
        $this->assertNull($kurang->ambang);

        // Sampel acak normal ikut ditinjau (5%, minimal satu).
        $this->assertTrue($hasil[$this->pegawai(2)->id]->perlu_ditinjau);

        $riwayat = RiwayatDeteksi::query()->where('jenis', 'fake_gps')->sole();
        $this->assertSame(StatusSinkronisasi::Sukses, $riwayat->status);
        $this->assertSame([26, 3, 1, 1], [$riwayat->jumlah_presensi, $riwayat->jumlah_diproses, $riwayat->jumlah_anomali, $riwayat->jumlah_data_kurang]);
        $this->assertSame('if-uji-2026.12.08', $riwayat->model_versi);
        $this->assertSame('perintah', $riwayat->pemicu);
    }

    public function test_d02_ml_service_mati_batch_gagal_tetapi_presensi_dan_titip_absen_tetap_jalan(): void
    {
        $this->mingguContoh();
        $this->mlMati = true;

        $this->artisan('presensi:deteksi-mingguan')->assertFailed();

        $fake = RiwayatDeteksi::query()->where('jenis', 'fake_gps')->sole();
        $this->assertSame(StatusSinkronisasi::Gagal, $fake->status);
        $this->assertStringContainsString('tidak dapat dihubungi', (string) $fake->pesan);
        $this->assertSame(StatusSinkronisasi::Sukses, RiwayatDeteksi::query()->where('jenis', 'titip_absen')->sole()->status);
        $this->assertSame(0, DeteksiAnomali::query()->count());

        // D04: presensi tetap bisa dilakukan walau ml-service mati.
        $this->travelTo(CarbonImmutable::parse('2026-12-07 06:30:00'));
        $this->masukSebagai($this->pegawai(2))->postJson('/api/v1/presensi', ['sesi_presensi_id' => $this->sesi('Datang SD')->id, ...$this->titikDi('GDG-SD-A'), 'akurasi' => 8])
            ->assertCreated();

        // Diulang setelah layanan hidup: tidak ada duplikasi.
        $this->mlMati = false;
        $this->artisan('presensi:deteksi-mingguan', ['--minggu' => self::SENIN])->assertSuccessful();
        $this->artisan('presensi:deteksi-mingguan', ['--minggu' => '2026-12-02'])->assertSuccessful(); // tanggal mana pun di minggu itu
        $this->assertSame(3, DeteksiAnomali::query()->count());
    }

    public function test_token_ml_salah_dicatat_jelas(): void
    {
        $this->mingguContoh();
        config(['integrasi.ml_service.token' => 'token-lain']);

        $this->artisan('presensi:deteksi-mingguan')->assertFailed();

        $this->assertStringContainsString('Token layanan ML ditolak', (string) RiwayatDeteksi::query()->where('jenis', 'fake_gps')->sole()->pesan);
    }

    public function test_deteksi_ulang_tidak_menimpa_tinjauan_admin(): void
    {
        $this->mingguContoh();
        $this->artisan('presensi:deteksi-mingguan')->assertSuccessful();
        $agus = DeteksiAnomali::query()->where('user_id', $this->pegawai(4)->id)->sole();
        $agus->forceFill(['tinjauan' => HasilTinjauan::Terkonfirmasi, 'catatan_tinjauan' => 'Mengaku pakai aplikasi lokasi palsu'])->save();

        $this->artisan('presensi:deteksi-mingguan')->assertSuccessful();

        $agus->refresh();
        $this->assertSame(HasilTinjauan::Terkonfirmasi, $agus->tinjauan);
        $this->assertSame(3, DeteksiAnomali::query()->count());
        $this->assertSame(2, RiwayatDeteksi::query()->where('jenis', 'fake_gps')->count());
    }

    public function test_minggu_yang_belum_berjalan_ditolak(): void
    {
        $this->artisan('presensi:deteksi-mingguan', ['--minggu' => '2026-12-14'])->assertFailed();
        $this->assertSame(0, RiwayatDeteksi::query()->count());
    }

    public function test_tanpa_presensi_batch_sukses_tanpa_memanggil_ml(): void
    {
        $this->artisan('presensi:deteksi-mingguan')->assertSuccessful();

        $this->assertSame([], $this->permintaanMl);
        $this->assertSame('Tidak ada presensi pada minggu ini.', RiwayatDeteksi::query()->where('jenis', 'fake_gps')->sole()->pesan);
    }

    public function test_d03_titip_absen_dua_pegawai_berdekatan_dalam_jarak_dan_waktu(): void
    {
        [$lat, $lng] = $this->tengahSd();
        $agus = $this->pegawai(4);
        $nur = $this->pegawai(2);
        $dewi = $this->pegawai(3);
        $bambang = $this->pegawai(1);

        // Agus lalu Nur Aini: 40 detik, ±1 m → indikasi.
        $a = $this->presensi($agus, 'Datang SD', '2026-12-01 06:40:00', $lat, $lng);
        $b = $this->presensi($nur, 'Datang SD', '2026-12-01 06:40:40', $lat + 0.000009, $lng);
        // Dewi 2 menit kemudian di titik yang sama → terlalu lama.
        $this->presensi($dewi, 'Datang SD', '2026-12-01 06:42:00', $lat, $lng);
        // Bambang 10 detik setelah Agus tetapi ±5,6 m → terlalu jauh.
        $this->presensi($bambang, 'Datang SD', '2026-12-01 06:40:10', $lat + 0.00005, $lng);
        // Hari lain, pasangan yang sama lagi → frekuensi 2.
        $this->presensi($agus, 'Datang SD', '2026-12-02 06:45:00', $lat, $lng);
        $this->presensi($nur, 'Datang SD', '2026-12-02 06:45:20', $lat, $lng + 0.000005);

        $this->artisan('presensi:deteksi-mingguan')->assertSuccessful();

        $indikasi = IndikasiTitipAbsen::query()->orderBy('tanggal')->get();
        $this->assertCount(2, $indikasi);
        $this->assertSame([$a->id, $b->id], [$indikasi[0]->presensi_a_id, $indikasi[0]->presensi_b_id]);
        $this->assertSame(40, $indikasi[0]->selisih_detik);
        $this->assertEqualsWithDelta(1.0, $indikasi[0]->jarak_meter, 0.05);

        $admin = $this->admin();
        $this->actingAs($admin)->get('/deteksi/titip-absen?minggu='.self::SENIN)
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Deteksi/TitipAbsen')
                ->where('data.ringkasan.indikasi', 2)
                ->where('data.ringkasan.pasangan', 1)
                ->where('data.ringkasan.berulang', 1)
                ->where('data.baris.0.frekuensi', 2));

        $this->actingAs($admin)->get('/deteksi/titip-absen/'.$indikasi[0]->id)
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Deteksi/TitipAbsenDetail')
                ->has('presensi', 2)
                ->has('kejadian_pasangan', 2)
                ->has('area', 1));
    }

    public function test_r01_r03_halaman_anomali_detail_tinjauan_dan_riwayat(): void
    {
        $this->mingguContoh();
        $this->artisan('presensi:deteksi-mingguan')->assertSuccessful();
        $sdm = $this->jadikanSdm($this->pegawai(14));
        $agus = DeteksiAnomali::query()->where('user_id', $this->pegawai(4)->id)->sole();

        $this->actingAs($sdm)->get('/deteksi/anomali')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Deteksi/Anomali')
                ->where('data.minggu', self::SENIN)
                ->where('data.ringkasan.anomali', 1)
                ->where('data.ringkasan.data_kurang', 1)
                ->where('data.baris.0.id', $agus->id) // anomali di atas
                ->where('data.status.fake_gps.status', 'sukses')
                ->where('auth.user.can.deteksi', true)
                ->missing('ml')
                ->loadDeferredProps(fn (Assert $p) => $p->where('ml.sehat.model_siap', true)));

        $this->actingAs($sdm)->get('/deteksi/anomali/'.$agus->id)
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Deteksi/AnomaliDetail')
                ->where('deteksi.label', 'anomali')
                ->has('presensi', 12)
                ->has('area', 1)
                ->has('riwayat', 1));

        $this->actingAs($sdm)->put("/deteksi/anomali/{$agus->id}/tinjauan", ['tinjauan' => 'salah'])->assertSessionHasErrors('tinjauan');
        $this->actingAs($sdm)->put("/deteksi/anomali/{$agus->id}/tinjauan", ['tinjauan' => 'terkonfirmasi', 'catatan' => 'Sudah diklarifikasi'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $agus->refresh();
        $this->assertSame(HasilTinjauan::Terkonfirmasi, $agus->tinjauan);
        $this->assertSame($sdm->id, $agus->ditinjau_oleh);
        $this->assertSame('Sudah diklarifikasi', $agus->catatan_tinjauan);
        // Tinjauan tidak mengubah kehadiran pegawai.
        $this->assertSame(12, Presensi::query()->where('user_id', $this->pegawai(4)->id)->count());

        $this->actingAs($sdm)->get('/deteksi/riwayat')
            ->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Deteksi/Riwayat')->has('riwayat.data', 2)->where('riwayat.meta.total', 2));
    }

    public function test_jalankan_deteksi_dari_halaman(): void
    {
        $this->mingguContoh();
        $admin = $this->admin();

        $this->actingAs($admin)->post('/deteksi/jalankan', ['minggu' => self::SENIN])->assertRedirect();
        $this->assertSame('manual', RiwayatDeteksi::query()->where('jenis', 'fake_gps')->sole()->pemicu);
        $this->assertSame($admin->id, RiwayatDeteksi::query()->where('jenis', 'fake_gps')->sole()->dipicu_oleh);

        $this->mlMati = true;
        $this->actingAs($admin)->post('/deteksi/jalankan', ['minggu' => self::SENIN])
            ->assertRedirect()
            ->assertInertiaFlash('toast.jenis', 'error');
    }

    public function test_hanya_admin_dan_sdm_yang_boleh_membuka_deteksi(): void
    {
        $this->mingguContoh();
        $this->artisan('presensi:deteksi-mingguan')->assertSuccessful();
        $id = DeteksiAnomali::query()->value('id');

        // Kepala unit & penyetuju pun tidak: hasil deteksi adalah dugaan kecurangan.
        foreach ([$this->pegawai(2), $this->pegawai(1)] as $u) {
            $this->actingAs($u)->get('/deteksi/anomali')->assertForbidden();
            $this->actingAs($u)->get("/deteksi/anomali/{$id}")->assertForbidden();
            // Aksi tulis web yang ditolak: kembali dengan toast galat (bootstrap/app.php), data tidak berubah.
            $this->actingAs($u)->put("/deteksi/anomali/{$id}/tinjauan", ['tinjauan' => 'bukan_anomali'])->assertInertiaFlash('toast.jenis', 'error');
            $this->actingAs($u)->post('/deteksi/jalankan', ['minggu' => self::SENIN])->assertInertiaFlash('toast.jenis', 'error');
            $this->actingAs($u)->get('/')->assertInertia(fn (Assert $p) => $p->where('auth.user.can.deteksi', false));
        }
        $this->assertSame(0, DeteksiAnomali::query()->whereNotNull('tinjauan')->count());
        $this->assertSame(1, RiwayatDeteksi::query()->where('jenis', 'fake_gps')->count());
    }

    public function test_ekspor_dataset_riil_dengan_label_tinjauan(): void
    {
        $this->mingguContoh();
        $this->artisan('presensi:deteksi-mingguan')->assertSuccessful();
        DeteksiAnomali::query()->where('user_id', $this->pegawai(4)->id)->update(['tinjauan' => HasilTinjauan::Terkonfirmasi]);
        DeteksiAnomali::query()->where('user_id', $this->pegawai(2)->id)->update(['tinjauan' => HasilTinjauan::BukanAnomali]);
        $berkas = storage_path('framework/testing/dataset-uji.csv');

        $this->artisan('presensi:ekspor-dataset', ['--dari' => self::SENIN, '--sampai' => '2026-12-06', '--keluar' => $berkas])->assertSuccessful();

        $baris = array_map(str_getcsv(...), file($berkas, FILE_IGNORE_NEW_LINES) ?: []);
        File::delete($berkas);
        $kolom = array_shift($baris);
        $this->assertSame(['presensi_id', 'sumber', 'user_id', 'kategori', 'gedung_id', 'sesi', 'tanggal', 'waktu', 'minggu_mulai', 'latitude', 'longitude', 'akurasi', 'label', 'label_model'], $kolom);
        $this->assertCount(26, $baris);

        $perUser = collect($baris)->map(fn ($b) => array_combine($kolom, $b))->groupBy('user_id');
        $this->assertSame(['1'], $perUser[(string) $this->pegawai(4)->id]->pluck('label')->unique()->values()->all());
        $this->assertSame(['0'], $perUser[(string) $this->pegawai(2)->id]->pluck('label')->unique()->values()->all());
        $this->assertSame([''], $perUser[(string) $this->pegawai(3)->id]->pluck('label')->unique()->values()->all());
        $this->assertSame(self::SENIN, $perUser[(string) $this->pegawai(4)->id]->first()['minggu_mulai']);
        $this->assertSame('pegawai', $perUser[(string) $this->pegawai(4)->id]->first()['sumber']);
    }

    public function test_senin_dari_tanggal_mana_pun(): void
    {
        $this->assertSame('2026-11-30', DeteksiMingguan::senin('2026-12-06')->format('Y-m-d'));
        $this->assertSame('2026-11-30', DeteksiMingguan::senin('2026-11-30 23:59:00')->format('Y-m-d'));
        $this->assertSame('2026-11-30', DeteksiMingguan::mingguLalu()->format('Y-m-d'));
    }
}
