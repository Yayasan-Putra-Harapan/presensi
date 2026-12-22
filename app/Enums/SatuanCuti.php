<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/**
 * Cara menghitung jumlah hari cuti (modul sementara, PLAN 5.6): hari kerja = tanggal yang pegawai
 * itu wajib presensi datang (akhir pekan & libur unitnya tidak terpotong); hari kalender = semua tanggal.
 */
enum SatuanCuti: string
{
    use PunyaOpsi;

    case HariKerja = 'hari_kerja';
    case HariKalender = 'hari_kalender';

    public function label(): string
    {
        return match ($this) {
            self::HariKerja => 'Hari kerja',
            self::HariKalender => 'Hari kalender',
        };
    }
}
