<?php

namespace App\Console\Commands;

use App\Services\Cuti\LayananKuotaCuti;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * MODUL SEMENTARA, lihat PLAN 7.5. Ekspor jenis cuti, penyesuaian kuota, dan cuti yang disetujui (dengan
 * jumlah hari) dikunci master_karyawan_id, untuk diimpor ke aplikasi tujuan saat kuota cuti dipindah.
 */
#[Signature('cuti:ekspor {--berkas= : Path berkas JSON (bawaan: storage/app/ekspor/cuti-YYYYMMDD.json)}')]
#[Description('Ekspor data kuota cuti (modul sementara) ke JSON berkunci ID Master Data')]
class EksporCuti extends Command
{
    public function handle(LayananKuotaCuti $kuota): int
    {
        $data = $kuota->ekspor();
        $berkas = (string) ($this->option('berkas') ?: storage_path('app/ekspor/cuti-'.now()->format('Ymd').'.json'));
        File::ensureDirectoryExists(dirname($berkas));
        File::put($berkas, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");

        $this->components->twoColumnDetail('Jenis cuti', (string) count($data['jenis_cuti']));
        $this->components->twoColumnDetail('Penyesuaian', (string) count($data['penyesuaian']));
        $this->components->twoColumnDetail('Cuti disetujui', (string) count($data['cuti_disetujui']));
        $this->components->info("Tersimpan di {$berkas}");

        return self::SUCCESS;
    }
}
