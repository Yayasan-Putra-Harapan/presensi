<?php

namespace App\Console\Commands;

use App\Exceptions\AksiDitolak;
use App\Services\Presensi\DataSintetis;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('presensi:data-sintetis
    {--minggu=5 : Banyak minggu penuh sebelum minggu ini (data dibuat sampai saat ini)}
    {--benih=20261208 : Benih acak; benih sama menghasilkan data sama}
    {--hapus : Hapus data sintetis dan kembalikan tanggal riwayat unit}')]
#[Description('Buat presensi sintetis berlabel (fake GPS, titip absen) di atas pegawai & area gedung hasil sinkronisasi. Bukan untuk produksi')]
class DataSintetisPresensi extends Command
{
    public function handle(DataSintetis $data): int
    {
        if (app()->isProduction()) {
            $this->components->error('Data sintetis tidak boleh dibuat di produksi.');

            return self::FAILURE;
        }

        try {
            return $this->option('hapus') ? $this->hapus($data) : $this->buat($data);
        } catch (AksiDitolak $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }
    }

    private function buat(DataSintetis $data): int
    {
        $minggu = max(1, (int) $this->option('minggu'));
        $sekarang = CarbonImmutable::now();
        $mulai = $sekarang->startOfWeek(CarbonInterface::MONDAY)->subWeeks($minggu);

        $r = $data->buat($mulai, $sekarang, (int) $this->option('benih'));

        $this->components->info("{$r['jumlah']} presensi sintetis untuk {$r['pegawai']} pegawai, {$r['mulai']} s.d. {$r['sampai']}.");
        $this->components->twoColumnDetail('Riwayat unit dimundurkan', (string) $r['riwayat_dimundurkan']);
        foreach ($r['per_status'] as $status => $n) {
            $this->components->twoColumnDetail("Status {$status}", (string) $n);
        }
        foreach ($r['per_gedung'] as $gedung => $n) {
            $this->components->twoColumnDetail($gedung, (string) $n);
        }

        $this->newLine();
        $this->line('  <options=bold>Label fake GPS</> (pegawai-minggu yang seharusnya terdeteksi anomali)');
        $this->table(['Pegawai', 'Minggu', 'Jenis', 'Presensi'], array_map(fn (array $f) => [$f['nama'], $f['minggu'], $f['jenis'], $f['jumlah']], $r['fake_gps']));
        $this->line('  <options=bold>Label titip absen</> (penitip tidak hadir; presensinya dibuat penolong)');
        $this->table(['Tanggal', 'Penolong', 'Penitip', 'Presensi penolong', 'Presensi penitip'], array_map(fn (array $t) => [$t['tanggal'], $t['penolong'], $t['penitip'], $t['presensi_penolong'], $t['presensi_penitip']], $r['titip_absen']));

        $this->components->bulletList([
            'Label lengkap: storage/app/private/'.DataSintetis::BERKAS,
            'Deteksi per minggu (ml-service hidup): php artisan presensi:deteksi-mingguan --minggu=YYYY-MM-DD',
            'Hapus semuanya: php artisan presensi:data-sintetis --hapus',
        ]);

        return self::SUCCESS;
    }

    private function hapus(DataSintetis $data): int
    {
        $r = $data->hapus();

        $this->components->info("Dihapus: {$r['presensi']} presensi sintetis, {$r['deteksi']} hasil deteksi. Riwayat unit dikembalikan: {$r['riwayat']}.");
        $this->components->warn('Bila PRESENSI_MULAI di .env dimundurkan untuk data sintetis, kembalikan ke tanggal mulai sebenarnya lalu jalankan `php artisan config:clear`.');

        return self::SUCCESS;
    }
}
