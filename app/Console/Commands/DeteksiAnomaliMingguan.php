<?php

namespace App\Console\Commands;

use App\Enums\StatusSinkronisasi;
use App\Services\Deteksi\DeteksiMingguan;
use App\Services\Deteksi\DeteksiSedangBerjalan;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Signature('presensi:deteksi-mingguan
    {--minggu= : Tanggal mana pun di minggu yang diproses (YYYY-MM-DD). Bawaan: minggu lalu}
    {--pemicu=perintah : Dicatat di riwayat: perintah, jadwal}')]
#[Description('Deteksi fake GPS (ml-service) dan titip absen untuk satu minggu presensi')]
class DeteksiAnomaliMingguan extends Command
{
    public function handle(DeteksiMingguan $deteksi): int
    {
        $opsi = $this->option('minggu');
        $pemicu = $this->option('pemicu') === 'jadwal' ? 'jadwal' : 'perintah';

        try {
            $senin = is_string($opsi) && $opsi !== '' ? DeteksiMingguan::senin($opsi) : DeteksiMingguan::mingguLalu();
            $hasil = $deteksi->jalankan($senin, $pemicu);
        } catch (DeteksiSedangBerjalan|InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info('Minggu '.$senin->translatedFormat('j F Y').' s.d. '.$senin->addDays(6)->translatedFormat('j F Y'));
        $gagal = false;
        foreach ($hasil as $riwayat) {
            $sukses = $riwayat->status === StatusSinkronisasi::Sukses;
            $gagal = $gagal || ! $sukses;
            $this->components->twoColumnDetail(
                $riwayat->jenis->label(),
                ($sukses ? '<fg=green>sukses</>' : '<fg=red>gagal</>').' · '.$riwayat->pesan,
            );
        }

        return $gagal ? self::FAILURE : self::SUCCESS;
    }
}
