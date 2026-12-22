<?php

namespace Tests\Feature;

use App\Models\Gedung;
use App\Models\Presensi;
use App\Models\RiwayatUnitPegawai;
use App\Services\Presensi\DataSintetis;
use App\Services\Presensi\Geo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\DataPresensi;
use Tests\TestCase;

/** presensi:data-sintetis: presensi berlabel di atas pegawai & area gedung hasil sinkronisasi. */
class DataSintetisTest extends TestCase
{
    use DataPresensi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        // Seperti Master Data sungguhan: riwayat unit dibuka pada PRESENSI_MULAI (Senin 7 Desember 2026).
        config(['presensi.mulai' => '2026-12-07']);
        $this->siapkanPresensi('2026-12-09 15:00:00');
    }

    public function test_ditolak_bila_presensi_mulai_lebih_akhir_dari_awal_data(): void
    {
        $this->artisan('presensi:data-sintetis', ['--minggu' => 2])
            ->expectsOutputToContain('Ubah PRESENSI_MULAI')
            ->assertFailed();

        $this->assertSame(0, Presensi::query()->count());
    }

    public function test_membuat_presensi_berlabel_di_dalam_area_lalu_menghapusnya(): void
    {
        config(['presensi.mulai' => '2026-11-23']);
        $riwayatAsli = RiwayatUnitPegawai::query()->pluck('mulai', 'id')->map(fn ($m) => $m->format('Y-m-d'))->all();

        $this->artisan('presensi:data-sintetis', ['--minggu' => 2])->assertSuccessful();

        $presensi = Presensi::query()->get();
        $this->assertGreaterThan(200, $presensi->count());
        $this->assertSame('2026-11-23', $presensi->min('tanggal')->format('Y-m-d'));
        $this->assertTrue($presensi->every(fn (Presensi $p) => str_contains((string) $p->user_agent, DataSintetis::PENANDA)));
        $this->assertTrue($presensi->every(fn (Presensi $p) => $p->waktu->lessThanOrEqualTo(now())));

        // Setiap titik ada di dalam poligon gedung yang dicatat (lolos geofence yang sama dengan aplikasi).
        $poligon = Gedung::query()->pluck('poligon', 'id');
        $this->assertTrue($presensi->every(fn (Presensi $p) => Geo::titikDalamPoligon($p->latitude, $p->longitude, $poligon[$p->gedung_id] ?? [])));

        $label = json_decode((string) Storage::disk('local')->get(DataSintetis::BERKAS), true);
        $this->assertSame(['konstan', 'jitter', 'sebagian'], array_column($label['fake_gps'], 'jenis'));
        $this->assertCount(4, $label['titip_absen']);

        // Fake GPS konstan: satu koordinat saja sepanjang minggunya.
        $konstan = $label['fake_gps'][0];
        $titik = $presensi->where('user_id', $konstan['user_id'])
            ->filter(fn (Presensi $p) => $p->tanggal->startOfWeek()->format('Y-m-d') === $konstan['minggu'])
            ->map(fn (Presensi $p) => $p->latitude.','.$p->longitude)->unique();
        $this->assertGreaterThanOrEqual(3, $konstan['jumlah']);
        $this->assertCount(1, $titik);

        // Titip absen: 5–60 detik setelah penolong, paling jauh 2 m, perangkat sama.
        foreach ($label['titip_absen'] as $t) {
            $a = $presensi->firstWhere('id', $t['presensi_penolong']);
            $b = $presensi->firstWhere('id', $t['presensi_penitip']);
            $this->assertNotNull($a);
            $this->assertNotNull($b);
            $this->assertNotSame($a->user_id, $b->user_id);
            $this->assertSame($a->user_agent, $b->user_agent);
            $this->assertLessThanOrEqual(60, $a->waktu->diffInSeconds($b->waktu));
            $this->assertLessThanOrEqual(2.01, Geo::jarakMeter($a->latitude, $a->longitude, $b->latitude, $b->longitude));
        }

        // Tidak boleh ditumpuk.
        $this->artisan('presensi:data-sintetis', ['--minggu' => 2])->expectsOutputToContain('sudah ada')->assertFailed();

        $this->artisan('presensi:data-sintetis', ['--hapus' => true])->assertSuccessful();
        $this->assertSame(0, Presensi::query()->count());
        $this->assertFalse(Storage::disk('local')->exists(DataSintetis::BERKAS));
        $this->assertSame($riwayatAsli, RiwayatUnitPegawai::query()->pluck('mulai', 'id')->map(fn ($m) => $m->format('Y-m-d'))->all());
    }

    public function test_benih_sama_menghasilkan_data_sama(): void
    {
        config(['presensi.mulai' => '2026-11-30']);

        $this->artisan('presensi:data-sintetis', ['--minggu' => 1])->assertSuccessful();
        $pertama = Presensi::query()->orderBy('id')->get(['user_id', 'tanggal', 'waktu', 'latitude', 'longitude'])->toArray();

        $this->artisan('presensi:data-sintetis', ['--hapus' => true])->assertSuccessful();
        $this->artisan('presensi:data-sintetis', ['--minggu' => 1])->assertSuccessful();

        $this->assertSame($pertama, Presensi::query()->orderBy('id')->get(['user_id', 'tanggal', 'waktu', 'latitude', 'longitude'])->toArray());
    }
}
