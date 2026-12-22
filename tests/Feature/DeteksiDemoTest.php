<?php

namespace Tests\Feature;

use App\Enums\LabelDeteksi;
use App\Models\DeteksiAnomali;
use App\Models\IndikasiTitipAbsen;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\PresensiDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\TiruLayananMl;
use Tests\TestCase;

/** Data demo (fixture) memuat bahan halaman Deteksi: satu pegawai fake GPS dan satu pasangan titip absen. */
class DeteksiDemoTest extends TestCase
{
    use RefreshDatabase, TiruLayananMl;

    public function test_seeder_demo_menghasilkan_anomali_dan_titip_absen_minggu_lalu(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-07 06:30:00'));
        $this->seed(PresensiDemoSeeder::class);
        $this->tiruLayananMl();

        $this->artisan('presensi:deteksi-mingguan')->assertSuccessful();

        $pegawai = fn (int $id) => User::query()->where('master_karyawan_id', $id)->firstOrFail();
        $anomali = DeteksiAnomali::query()->where('label', LabelDeteksi::Anomali)->pluck('user_id')->all();
        $this->assertSame([$pegawai(9)->id], $anomali); // Rudi
        $this->assertGreaterThan(15, DeteksiAnomali::query()->where('label', LabelDeteksi::Normal)->count());

        $pasangan = IndikasiTitipAbsen::query()->get()->map(fn (IndikasiTitipAbsen $i) => [$i->user_a_id, $i->user_b_id]);
        $this->assertContains([$pegawai(2)->id, $pegawai(3)->id], $pasangan->all()); // Nur Aini lalu Dewi
    }
}
