<?php

namespace Tests\Feature;

use App\Models\Gedung;
use App\Models\HariLibur;
use App\Models\Unit;
use App\Services\Presensi\JadwalSesi;
use App\Services\Presensi\LayananSesiPresensi;
use App\Services\Presensi\StatusKehadiran;
use Carbon\CarbonImmutable;
use Database\Seeders\JamKerjaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\DataPresensi;
use Tests\TestCase;

/** Jam kerja & libur per unit (PLAN 5.1, 5.2): G04, G10, G16, G17. */
class JadwalTest extends TestCase
{
    use DataPresensi, RefreshDatabase;

    public function test_guru_sd_tidak_wajib_sesi_smp(): void
    {
        $this->siapkanPresensi();
        $sesi = app(JadwalSesi::class)->untuk($this->pegawai(2))->pluck('nama')->all();

        $this->assertSame(['Datang SD', 'Pulang SD'], $sesi);
    }

    public function test_sabtu_memakai_sesi_pulang_sabtu_dan_pg_tk_tidak_wajib(): void
    {
        $this->siapkanPresensi('2026-12-12 06:30:00'); // Sabtu

        $this->assertSame(['Datang SD', 'Pulang SD (Sabtu)'], app(JadwalSesi::class)->untuk($this->pegawai(2))->pluck('nama')->all());
        $this->assertTrue(app(JadwalSesi::class)->untuk($this->pegawai(16))->isEmpty()); // guru PG
    }

    public function test_g04_libur_sd_tidak_meliburkan_smp(): void
    {
        $this->siapkanPresensi();
        $libur = HariLibur::query()->create(['mulai' => '2026-12-07', 'selesai' => '2026-12-07', 'keterangan' => 'Ujian SD']);
        $libur->unit()->sync([Unit::query()->where('kode', 'SD')->value('id')]);

        $this->assertTrue(app(JadwalSesi::class)->untuk($this->pegawai(2))->isEmpty());
        $this->assertCount(2, app(JadwalSesi::class)->untuk($this->pegawai(7)));
        $this->assertSame('Ujian SD', app(JadwalSesi::class)->liburPengguna($this->pegawai(2)));
    }

    public function test_g10_datang_sd_dan_smp_tidak_bentrok_tetapi_dua_datang_satu_unit_ditolak(): void
    {
        $this->siapkanPresensi();
        // Seeder sudah membuat Datang SD & Datang SMP pada jam yang sama tanpa bentrok.
        $this->assertSame($this->sesi('Datang SD')->jam_mulai, $this->sesi('Datang SMP')->jam_mulai);

        $this->expectException(ValidationException::class);
        app(LayananSesiPresensi::class)->simpan([
            'nama' => 'Datang SD pagi',
            'jenis' => 'datang',
            'kategori' => ['guru'],
            'unit_ids' => [Unit::query()->where('kode', 'SD')->value('id')],
            'hari' => [1],
            'jam_mulai' => '05:00',
            'jam_selesai' => '06:00',
            'batas_tepat_waktu' => null,
            'gedung_ids' => [],
            'is_active' => true,
        ]);
    }

    public function test_sesi_berakhir_dengan_berlaku_sampai_rekap_lama_tetap(): void
    {
        $this->siapkanPresensi();
        $sesi = $this->sesi('Datang SD');
        $baru = app(LayananSesiPresensi::class)->ganti($sesi->load(['unit', 'gedung']), [
            'nama' => 'Datang SD', 'jenis' => 'datang', 'kategori' => ['guru', 'karyawan'],
            'unit_ids' => $sesi->unit->modelKeys(), 'hari' => [1, 2, 3, 4, 5, 6],
            'jam_mulai' => '06:30', 'jam_selesai' => '07:45', 'batas_tepat_waktu' => '07:00',
            'berlaku_mulai' => '2026-12-14', 'gedung_ids' => [], 'is_active' => true,
        ])->data;

        $jadwal = app(JadwalSesi::class);
        $this->assertSame($sesi->id, $jadwal->untuk($this->pegawai(2), CarbonImmutable::parse('2026-12-11'))->first()?->id);
        $this->assertSame($baru->id, $jadwal->untuk($this->pegawai(2), CarbonImmutable::parse('2026-12-14'))->first()?->id);
    }

    public function test_g16_gedung_tanpa_area_tidak_bisa_dipilih_sebagai_lokasi_sah(): void
    {
        $this->siapkanPresensi();
        $sdB = Gedung::query()->where('kode', 'GDG-SD-B')->firstOrFail();
        $this->assertFalse($sdB->bisaDipakai());

        $this->expectException(ValidationException::class);
        app(LayananSesiPresensi::class)->perbarui($this->sesi('Pulang SD'), [
            'nama' => 'Pulang SD', 'jenis' => 'pulang', 'kategori' => ['guru', 'karyawan'],
            'unit_ids' => [Unit::query()->where('kode', 'SD')->value('id')], 'hari' => [1, 2, 3, 4, 5],
            'jam_mulai' => '13:30', 'jam_selesai' => '16:30', 'batas_tepat_waktu' => null,
            'gedung_ids' => [$sdB->id], 'is_active' => true,
        ]);
    }

    public function test_g17_pegawai_masuk_tanggal_15_tidak_alpa_sebelumnya(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-20 18:00:00'));
        $this->tiruMasterDariFixture();
        $this->ubahKaryawanMaster(3, ['tanggal_masuk' => '2026-12-15']);
        $this->sinkron();
        $this->seed(JamKerjaDemoSeeder::class);

        $catatan = app(StatusKehadiran::class)->rentang($this->pegawai(3), CarbonImmutable::parse('2026-12-01'), CarbonImmutable::parse('2026-12-20'));
        $tanggal = array_unique(array_map(fn ($c) => $c->tanggal, $catatan));

        $this->assertSame('2026-12-15', min($tanggal));
        $this->assertSame(5, StatusKehadiran::ringkas($catatan)['hari_wajib']); // Selasa–Sabtu 15–19 Des
    }
}
