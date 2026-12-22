<?php

namespace App\Console\Commands;

use App\Services\Persetujuan\LayananPenyetuju;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/** MODUL SEMENTARA, lihat PLAN 7.5. Ekspor penunjukan penyetuju per unit, dikunci ID Master Data. */
#[Signature('penyetuju:ekspor {--berkas= : Path berkas JSON (bawaan: storage/app/ekspor/penyetuju-YYYYMMDD.json)}')]
#[Description('Ekspor penunjukan penyetuju unit (modul sementara) ke JSON berkunci ID Master Data')]
class EksporPenyetuju extends Command
{
    public function handle(LayananPenyetuju $penyetuju): int
    {
        $data = ['dibuat' => now()->toIso8601String(), 'penyetuju' => $penyetuju->ekspor()];
        $berkas = (string) ($this->option('berkas') ?: storage_path('app/ekspor/penyetuju-'.now()->format('Ymd').'.json'));
        File::ensureDirectoryExists(dirname($berkas));
        File::put($berkas, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");

        $this->components->info(count($data['penyetuju'])." penunjukan tersimpan di {$berkas}");

        return self::SUCCESS;
    }
}
