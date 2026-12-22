<?php

namespace App\Console\Commands;

use App\Enums\StatusSinkronisasi;
use App\Services\MasterData\Sinkronisasi;
use App\Services\MasterData\SinkronisasiSedangBerjalan;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('master:sinkron
    {--bagian=* : Bagian yang disinkronkan: unit, gedung, pegawai (bawaan: semua, berurutan)}
    {--pemicu=perintah : Dicatat di riwayat: perintah, jadwal}')]
#[Description('Tarik unit, bangunan, dan pegawai dari Master Data ke tabel cermin')]
class SinkronMasterData extends Command
{
    public function handle(Sinkronisasi $sinkronisasi): int
    {
        /** @var list<string> $bagian */
        $bagian = array_values((array) $this->option('bagian'));
        $pemicu = in_array($this->option('pemicu'), ['perintah', 'jadwal'], true) ? (string) $this->option('pemicu') : 'perintah';

        try {
            $riwayat = $sinkronisasi->jalankan($bagian === [] ? Sinkronisasi::BAGIAN : $bagian, $pemicu);
        } catch (SinkronisasiSedangBerjalan $e) {
            $this->components->warn($e->getMessage());

            return self::FAILURE;
        }

        if ($riwayat->status !== StatusSinkronisasi::Sukses) {
            $this->components->error((string) $riwayat->pesan);

            return self::FAILURE;
        }

        $this->components->info((string) $riwayat->pesan);

        foreach ($riwayat->ringkasan ?? [] as $nama => $isi) {
            $this->components->twoColumnDetail("<fg=cyan>{$nama}</>");
            foreach ($isi['jumlah'] as $kunci => $n) {
                $this->components->twoColumnDetail(str_replace('_', ' ', $kunci), (string) $n);
            }
            foreach ($isi['konflik'] as $pesan) {
                $this->components->warn($pesan);
            }
        }

        return self::SUCCESS;
    }
}
