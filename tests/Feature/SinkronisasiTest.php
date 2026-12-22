<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatusMaster;
use App\Enums\StatusSinkronisasi;
use App\Models\Gedung;
use App\Models\JenisCuti;
use App\Models\Presensi;
use App\Models\RiwayatSinkronisasi;
use App\Models\RiwayatUnitPegawai;
use App\Models\SesiPresensi;
use App\Models\Unit;
use App\Models\User;
use App\Services\MasterData\FakeMasterDataClient;
use App\Services\MasterData\MasterDataClient;
use App\Services\MasterData\Sinkronisasi;
use App\Services\Presensi\JadwalSesi;
use App\Services\Presensi\RekapPegawai;
use Carbon\CarbonImmutable;
use Database\Seeders\PresensiDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\DataPresensi;
use Tests\TestCase;

/** Sinkronisasi Master Data (PLAN 4.2): G11, G14, G15, G16, G19, dan pemisahan data demo vs Master Data asli. */
class SinkronisasiTest extends TestCase
{
    use DataPresensi, RefreshDatabase;

    public function test_sinkron_membuat_cermin_unit_gedung_pegawai_dan_riwayat_unit(): void
    {
        $this->siapkanPresensi('2026-12-01 01:00:00', jamKerja: false);

        $this->assertDatabaseCount('unit', 6);
        $this->assertDatabaseCount('gedung', 8);
        $this->assertSame(23, User::query()->pegawai()->count()); // karyawan 5 nonaktif tidak disalin
        $this->assertSame('2015-07-13', RiwayatUnitPegawai::query()->where('user_id', $this->pegawai(2)->id)->value('mulai')?->format('Y-m-d'));
        $this->assertNull(Gedung::query()->where('kode', 'GDG-SD-B')->value('poligon'));
    }

    public function test_g14_kategori_dan_peran_turunan_mengikuti_peran_master(): void
    {
        $this->siapkanPresensi(jamKerja: false);

        $this->assertSame('guru', $this->pegawai(10)->kategori?->value); // [staf, guru]
        $this->assertSame('karyawan', $this->pegawai(9)->kategori?->value);
        $this->assertTrue($this->pegawai(1)->kepalaUnit());
        $this->assertSame('guru', $this->pegawai(1)->kategori?->value);
        $this->assertTrue($this->pegawai(23)->pimpinan());

        $this->ubahKaryawanMaster(1, ['roles' => ['guru']]);
        $this->sinkron();
        $this->assertFalse($this->pegawai(1)->kepalaUnit());
    }

    public function test_g11_mutasi_sd_ke_smp_rekap_lama_tetap_sd(): void
    {
        $this->siapkanPresensi('2026-12-01 01:00:00');
        $guru = $this->pegawai(2);

        $this->travelTo(CarbonImmutable::parse('2026-12-07 01:00:00'));
        $this->ubahKaryawanMaster(2, ['unit_id' => 4]);
        $this->sinkron();

        $riwayat = RiwayatUnitPegawai::query()->with('unit')->where('user_id', $guru->id)->orderBy('mulai')->get();
        $this->assertSame([['SD', '2015-07-13', '2026-12-06'], ['SMP', '2026-12-07', null]],
            $riwayat->map(fn ($r) => [$r->unit->kode, $r->mulai->format('Y-m-d'), $r->selesai?->format('Y-m-d')])->all());

        $jadwal = app(JadwalSesi::class);
        $this->assertSame('Datang SD', $jadwal->untuk($guru->refresh(), CarbonImmutable::parse('2026-12-04'))->first()?->nama);
        $this->assertSame('Datang SMP', $jadwal->untuk($guru, CarbonImmutable::parse('2026-12-08'))->first()?->nama);

        // Rekap SD minggu lalu tetap memuat guru itu; rekap SMP minggu lalu tidak.
        $admin = $this->admin();
        $sd = (int) Unit::query()->where('kode', 'SD')->value('id');
        $smp = (int) Unit::query()->where('kode', 'SMP')->value('id');
        $minggu = [CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-05')];
        $this->assertContains($guru->id, array_column(array_column(app(RekapPegawai::class)->data($admin, ...$minggu, unitId: $sd)['baris'], 'user'), 'id'));
        $this->assertNotContains($guru->id, array_column(array_column(app(RekapPegawai::class)->data($admin, ...$minggu, unitId: $smp)['baris'], 'user'), 'id'));
    }

    public function test_g15_hilang_dari_daftar_404_dihapus_200_tidak_diubah(): void
    {
        $this->siapkanPresensi('2026-12-01 01:00:00', jamKerja: false);
        $token = $this->pegawai(7)->createToken('uji');

        $this->travelTo(CarbonImmutable::parse('2026-12-07 01:00:00'));
        $this->karyawanTersembunyi = [2];
        $this->hapusKaryawanMaster(7);
        $this->sinkron();

        $hilang = $this->pegawai(7);
        $this->assertSame(StatusMaster::Dihapus, $hilang->status_master);
        $this->assertFalse($hilang->is_active);
        $this->assertSame('2026-12-06', RiwayatUnitPegawai::query()->where('user_id', $hilang->id)->value('selesai')?->format('Y-m-d'));
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->accessToken->id]);

        $tetap = $this->pegawai(2);
        $this->assertTrue($tetap->is_active);
        $this->assertSame(StatusMaster::Aktif, $tetap->status_master);
    }

    public function test_nonaktif_di_master_menutup_riwayat_dan_aktif_lagi_membuka_baru(): void
    {
        $this->siapkanPresensi('2026-12-01 01:00:00', jamKerja: false);
        $this->travelTo(CarbonImmutable::parse('2026-12-07 01:00:00'));
        $this->ubahKaryawanMaster(4, ['is_aktif' => false]);
        $this->sinkron();
        $this->assertFalse($this->pegawai(4)->is_active);

        $this->travelTo(CarbonImmutable::parse('2026-12-10 01:00:00'));
        $this->ubahKaryawanMaster(4, ['is_aktif' => true]);
        $this->sinkron();
        $this->assertSame(['2026-12-06', null], RiwayatUnitPegawai::query()->where('user_id', $this->pegawai(4)->id)->orderBy('mulai')->get()
            ->map(fn ($r) => $r->selesai?->format('Y-m-d'))->all());
    }

    public function test_g16_area_diubah_di_master_ikut_setelah_sinkron(): void
    {
        $this->siapkanPresensi(jamKerja: false);
        $this->ubahAreaBangunan('GDG-SD-B', $this->areaGeoJson(-7.4250, 109.2280));
        $this->sinkron();

        $gedung = Gedung::query()->where('kode', 'GDG-SD-B')->firstOrFail();
        $this->assertTrue($gedung->bisaDipakai());
        $this->assertEqualsWithDelta(-7.4252, $gedung->poligon[0][0], 0.00001);
    }

    public function test_g19_hak_sdm_dan_wajib_presensi_tidak_tertimpa_sinkron(): void
    {
        $this->siapkanPresensi(jamKerja: false);
        $admin = $this->admin();
        $this->actingAs($admin)->put('/master/pengguna/'.$this->pegawai(14)->id, ['role' => 'sdm', 'wajib_presensi' => true])->assertSessionHasNoErrors();
        $this->actingAs($admin)->put('/master/pengguna/'.$this->pegawai(23)->id, ['role' => '', 'wajib_presensi' => false])->assertSessionHasNoErrors();
        // Identitas dari Master Data tidak bisa diubah di sini.
        $this->actingAs($admin)->put('/master/pengguna/'.$this->pegawai(2)->id, ['name' => 'Nama Lain', 'role' => '', 'wajib_presensi' => true])->assertSessionHasErrors('name');

        $this->sinkron();

        $this->assertSame(Role::Sdm, $this->pegawai(14)->role);
        $this->assertFalse($this->pegawai(23)->wajib_presensi);
    }

    public function test_sinkron_dari_halaman_hanya_admin(): void
    {
        $this->siapkanPresensi(jamKerja: false);
        $this->actingAs($this->jadikanSdm($this->pegawai(14)))->postJson('/master/sinkronisasi')->assertForbidden();
        $this->actingAs($this->admin())->post('/master/sinkronisasi')->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_database_demo_tidak_boleh_disambung_ke_master_data_sungguhan(): void
    {
        $this->siapkanPresensi(jamKerja: false);
        RiwayatSinkronisasi::query()->update(['sumber' => 'fake']); // seolah diisi PresensiDemoSeeder
        $this->ubahKaryawanMaster(2, ['nama' => 'Orang Lain']);

        $riwayat = app(Sinkronisasi::class)->jalankan();

        $this->assertSame(StatusSinkronisasi::Gagal, $riwayat->status);
        $this->assertStringContainsString('data demo dari fixture', (string) $riwayat->pesan);
        $this->assertNotSame('Orang Lain', $this->pegawai(2)->name);

        $this->post('/login', ['login' => $this->karyawanTiruan[6]['nip'], 'password' => 'password'])
            ->assertSessionHasErrors(['login' => 'Login pegawai belum bisa dipakai karena data aplikasi belum sesuai dengan Master Data. Hubungi admin aplikasi.']);
        $this->assertGuest();

        // Admin lokal tetap bisa masuk dan melihat penyebabnya di panel sinkronisasi.
        $admin = $this->admin();
        $this->post('/login', ['login' => $admin->email, 'password' => 'password'])->assertRedirect('/');
        $this->get('/master/pengguna')->assertInertia(fn ($p) => $p
            ->where('sinkronisasi.meta.bentrok', fn ($pesan) => str_contains((string) $pesan, 'migrate:fresh')));
    }

    public function test_fixture_tidak_boleh_menimpa_data_master_data_sungguhan(): void
    {
        $this->siapkanPresensi(jamKerja: false);
        $this->app->instance(MasterDataClient::class, new FakeMasterDataClient(
            (string) config('master_data.fixtures'),
            (string) config('master_data.fake_password'),
        ));

        $riwayat = app(Sinkronisasi::class)->jalankan();

        $this->assertSame(StatusSinkronisasi::Gagal, $riwayat->status);
        $this->assertStringContainsString('MDM_DRIVER=fake', (string) $riwayat->pesan);
        $this->expectException(RuntimeException::class);
        $this->seed(PresensiDemoSeeder::class);
    }

    public function test_seeder_mode_master_data_sungguhan_tanpa_data_demo(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 06:30:00'));
        $this->tiruMasterDariFixture(); // driver http (phpunit.xml), bukan fixture langsung

        $this->seed();

        $this->assertSame(23, User::query()->pegawai()->count());
        $this->assertTrue(User::query()->where('role', Role::Admin->value)->exists());
        $this->assertTrue(JenisCuti::query()->exists());
        $this->assertTrue(SesiPresensi::query()->exists());
        $this->assertSame(0, Presensi::query()->count());
        $this->assertSame(0, User::query()->where('role', Role::Sdm->value)->count());
        $this->assertSame('http', RiwayatSinkronisasi::query()->value('sumber'));
    }

    public function test_seeder_mode_master_data_sungguhan_melewati_unit_yang_gedungnya_tanpa_area(): void
    {
        $this->tiruMasterDariFixture();
        foreach ($this->bangunanTiruan as $b) {
            if ($b['kode_bangunan'] !== 'GDG-SMP') {
                $this->ubahAreaBangunan($b['kode_bangunan'], null);
            }
        }

        $this->seed();

        $this->assertSame(23, User::query()->pegawai()->count());
        $this->assertEqualsCanonicalizing(
            ['Datang SMP', 'Pulang SMP', 'Pulang SMP (Sabtu)'],
            SesiPresensi::query()->pluck('nama')->all(),
        );
    }

    public function test_seeder_mode_master_data_sungguhan_tetap_membuat_admin_saat_master_mati(): void
    {
        $this->tiruMasterDariFixture();
        $this->masterMati = true;

        $this->seed();

        $this->assertTrue(User::query()->where('role', Role::Admin->value)->exists());
        $this->assertSame(0, User::query()->pegawai()->count());
        $this->assertSame(0, SesiPresensi::query()->count());
        $this->assertSame(StatusSinkronisasi::Gagal, RiwayatSinkronisasi::query()->value('status'));
    }
}
