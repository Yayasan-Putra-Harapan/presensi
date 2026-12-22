<?php

namespace App\Console\Commands;

use App\Enums\HasilTinjauan;
use App\Models\DeteksiAnomali;
use App\Models\Presensi;
use App\Services\Deteksi\DeteksiMingguan;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Dataset riil untuk pelatihan ulang (PLAN SiBoard 4.8): satu baris per presensi + label tinjauan admin
 * per (pegawai, minggu). Dibaca ml-service: python train.py --data <csv> --sumber riil.
 *
 * Tanpa nama, NIP, atau unit: hanya user_id internal aplikasi ini. Berkas tetap data pribadi (lokasi
 * pegawai), jadi simpan di luar repo dan hapus setelah dipakai.
 */
#[Signature('presensi:ekspor-dataset
    {--dari= : Tanggal awal (YYYY-MM-DD), dibulatkan ke Senin}
    {--sampai= : Tanggal akhir (YYYY-MM-DD), bawaan: akhir minggu lalu}
    {--keluar= : Jalur berkas CSV. Bawaan: storage/app/private/dataset/presensi-pegawai-<dari>-<sampai>.csv}')]
#[Description('Ekspor presensi + label tinjauan anomali ke CSV untuk pelatihan ulang ml-service')]
class EksporDatasetPresensi extends Command
{
    private const KOLOM = ['presensi_id', 'sumber', 'user_id', 'kategori', 'gedung_id', 'sesi', 'tanggal', 'waktu', 'minggu_mulai', 'latitude', 'longitude', 'akurasi', 'label', 'label_model'];

    public function handle(): int
    {
        $sampai = is_string($this->option('sampai')) && $this->option('sampai') !== ''
            ? CarbonImmutable::parse($this->option('sampai'))
            : DeteksiMingguan::mingguLalu()->addDays(6);
        $dari = is_string($this->option('dari')) && $this->option('dari') !== ''
            ? DeteksiMingguan::senin($this->option('dari'))
            : DeteksiMingguan::senin($sampai)->subWeeks(7);

        if ($dari->greaterThan($sampai)) {
            $this->components->error('--dari harus sebelum --sampai.');

            return self::FAILURE;
        }

        $keluar = is_string($this->option('keluar')) && $this->option('keluar') !== ''
            ? $this->option('keluar')
            : storage_path("app/private/dataset/presensi-pegawai-{$dari->format('Ymd')}-{$sampai->format('Ymd')}.csv");
        File::ensureDirectoryExists(dirname($keluar));

        // Label per (user, minggu): 1 = terkonfirmasi, 0 = bukan anomali, kosong = belum ditinjau.
        $label = DeteksiAnomali::query()
            ->whereBetween('minggu_mulai', [$dari->format('Y-m-d'), $sampai->format('Y-m-d')])
            ->get(['user_id', 'minggu_mulai', 'label', 'tinjauan'])
            ->keyBy(fn (DeteksiAnomali $d) => $d->user_id.'|'.$d->minggu_mulai->format('Y-m-d'));

        $berkas = fopen($keluar, 'w');
        if ($berkas === false) {
            $this->components->error("Tidak bisa menulis {$keluar}.");

            return self::FAILURE;
        }
        fputcsv($berkas, self::KOLOM, ',', '"', '');

        $jumlah = 0;
        Presensi::query()
            ->with('user:id,kategori')
            ->whereBetween('tanggal', [$dari->format('Y-m-d'), $sampai->format('Y-m-d')])
            ->orderBy('id')
            ->chunkById(2000, function ($daftar) use ($berkas, $label, &$jumlah) {
                foreach ($daftar as $p) {
                    /** @var Presensi $p */
                    $minggu = DeteksiMingguan::senin($p->tanggal)->format('Y-m-d');
                    $d = $label->get($p->user_id.'|'.$minggu);
                    fputcsv($berkas, [
                        $p->id,
                        'pegawai',
                        $p->user_id,
                        $p->user->kategori?->value,
                        $p->gedung_id,
                        $p->sesi_presensi_id,
                        $p->tanggal->format('Y-m-d'),
                        $p->waktu->format('Y-m-d\TH:i:s'),
                        $minggu,
                        sprintf('%.10f', $p->latitude),
                        sprintf('%.10f', $p->longitude),
                        $p->akurasi,
                        match ($d?->tinjauan) {
                            HasilTinjauan::Terkonfirmasi => 1,
                            HasilTinjauan::BukanAnomali => 0,
                            null => '',
                        },
                        $d?->label->value,
                    ], ',', '"', '');
                    $jumlah++;
                }
            });
        fclose($berkas);

        $ditinjau = $label->filter(fn (DeteksiAnomali $d) => $d->tinjauan !== null)->count();
        $this->components->info("{$jumlah} presensi ({$dari->format('Y-m-d')} s.d. {$sampai->format('Y-m-d')}), {$ditinjau} pegawai-minggu sudah ditinjau → {$keluar}");
        if ($ditinjau < 40) {
            $this->components->warn('Label tinjauan masih sedikit (< 40). Pelatihan ulang belum stabil; tinjau lebih banyak hasil dulu.');
        }

        return self::SUCCESS;
    }
}
