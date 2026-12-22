<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Produksi: hanya admin lokal pertama (ADMIN_AWAL_* di .env). Pegawai, unit, dan gedung datang dari
     * sinkronisasi Master Data; jam kerja, libur, penyetuju, dan jenis cuti diatur admin/sdm.
     *
     * Selain produksi, mengikuti MDM_DRIVER:
     *  - fake: data demo lengkap dari fixture (PresensiDemoSeeder, termasuk admin demo)
     *  - http: tersambung ke Master Data sungguhan, tanpa data demo (MasterDataSungguhanSeeder)
     */
    public function run(): void
    {
        $this->call(match (true) {
            app()->isProduction() => AdminSeeder::class,
            config('master_data.driver') === 'fake' => PresensiDemoSeeder::class,
            default => MasterDataSungguhanSeeder::class,
        });
    }
}
