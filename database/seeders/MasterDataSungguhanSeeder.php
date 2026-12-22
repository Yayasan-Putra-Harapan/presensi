<?php

namespace Database\Seeders;

use App\Enums\StatusSinkronisasi;
use App\Services\MasterData\Sinkronisasi;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Lokal/staging yang tersambung ke server Master Data sungguhan (MDM_DRIVER=http), seperti SiBoard.
 * Tidak ada data demo: ID pegawai fixture bisa sama dengan ID pegawai asli (lihat PenjagaSumber).
 *
 *  1. admin lokal (ADMIN_AWAL_* atau admin@presensi.test / password)
 *  2. contoh jenis cuti (PLAN 5.6)
 *  3. sinkronisasi unit, gedung, pegawai dari Master Data (butuh MDM_API_TOKEN)
 *  4. contoh jam kerja untuk unit yang kodenya dikenal (PG, TK, SD, SMP, SMA, BOARDING)
 *
 * Bila sinkronisasi gagal (token kosong/salah, server mati), langkah 4 dilewati; jalankan lagi setelah
 * diperbaiki: php artisan master:sinkron && php artisan db:seed --class=JamKerjaDemoSeeder
 */
class MasterDataSungguhanSeeder extends Seeder
{
    public function run(Sinkronisasi $sinkronisasi): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Produksi hanya memakai AdminSeeder; jenis cuti & jam kerja diatur admin/sdm.');
        }

        $this->call([AdminSeeder::class, JenisCutiSeeder::class]);

        $riwayat = $sinkronisasi->jalankan(Sinkronisasi::BAGIAN, 'seeder');

        if ($riwayat->status !== StatusSinkronisasi::Sukses) {
            $this->command?->warn("  Sinkronisasi Master Data gagal: {$riwayat->pesan}");
            $this->command?->line('  Setelah diperbaiki: php artisan master:sinkron && php artisan db:seed --class=JamKerjaDemoSeeder');

            return;
        }

        $this->command?->line("  Sinkronisasi Master Data: {$riwayat->pesan}");
        $this->call(JamKerjaDemoSeeder::class);
    }
}
