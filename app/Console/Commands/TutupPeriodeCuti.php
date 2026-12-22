<?php

namespace App\Console\Commands;

use App\Services\Cuti\LayananKuotaCuti;
use App\Services\Cuti\PeriodeCuti;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * MODUL SEMENTARA, lihat PLAN 5.6. Akhir periode cuti: sisa hangus, atau dibawa paling banyak
 * CUTI_BAWA_SISA_MAKS hari sebagai penyesuaian di periode berikutnya. Aman dijalankan ulang.
 */
#[Signature('cuti:tutup-periode {periode? : Tahun awal periode yang ditutup (bawaan: periode sebelum sekarang)}')]
#[Description('Bawa sisa cuti ke periode berikutnya sesuai CUTI_BAWA_SISA_MAKS')]
class TutupPeriodeCuti extends Command
{
    public function handle(LayananKuotaCuti $kuota): int
    {
        $arg = $this->argument('periode');
        $periode = is_numeric($arg) ? (int) $arg : PeriodeCuti::sekarang() - 1;
        $hasil = $kuota->tutupPeriode($periode);

        if ($hasil['maks'] === 0) {
            $this->components->info('CUTI_BAWA_SISA_MAKS = 0: sisa cuti periode '.PeriodeCuti::label($periode).' hangus, tidak ada yang dibawa.');

            return self::SUCCESS;
        }

        $this->components->info('Periode '.PeriodeCuti::label($periode).": {$hasil['dibawa']} hari dibawa untuk {$hasil['pegawai']} pegawai (maks. {$hasil['maks']} hari per jenis).");

        return self::SUCCESS;
    }
}
