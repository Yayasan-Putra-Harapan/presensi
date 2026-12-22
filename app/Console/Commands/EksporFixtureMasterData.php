<?php

namespace App\Console\Commands;

use App\Services\MasterData\HttpMasterDataClient;
use App\Services\MasterData\MasterDataTidakTersedia;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Menyalin data dari server Master Data (dev/staging) menjadi fixture, supaya data dummy semua tim
 * berasal dari satu sumber. Hanya field yang dipakai aplikasi ini yang disimpan: NIK, alamat, tanggal
 * lahir, dan kontak pribadi tidak ikut.
 */
#[Signature('master:ekspor-fixture {--folder= : Folder tujuan (bawaan: config master_data.fixtures)}')]
#[Description('Simpan unit, karyawan, dan bangunan dari server Master Data ke fixture JSON (tanpa data pribadi sensitif)')]
class EksporFixtureMasterData extends Command
{
    public function handle(): int
    {
        $token = config('master_data.token');

        $client = new HttpMasterDataClient(
            url: (string) config('master_data.url'),
            token: is_string($token) ? $token : null,
            timeout: (int) config('master_data.timeout'),
            perHalaman: (int) config('master_data.per_halaman'),
            namaPerangkat: (string) config('master_data.nama_perangkat'),
        );

        try {
            $data = $client->eksporRingkas();
        } catch (MasterDataTidakTersedia $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $folder = (string) ($this->option('folder') ?: config('master_data.fixtures'));
        File::ensureDirectoryExists($folder);

        foreach ($data as $nama => $baris) {
            $path = $folder.DIRECTORY_SEPARATOR."{$nama}.json";
            File::put($path, json_encode(['data' => $baris], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
            $this->components->twoColumnDetail($path, count($baris).' baris');
        }

        $this->components->info('Fixture diperbarui. Jalankan dengan MDM_DRIVER=fake untuk memakai data ini tanpa server Master Data.');

        return self::SUCCESS;
    }
}
