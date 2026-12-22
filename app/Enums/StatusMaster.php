<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/**
 * Status pegawai cermin menurut Master Data. Hanya `aktif` yang boleh masuk dan wajib presensi;
 * users.is_active akun Master Data selalu mengikuti status ini.
 */
enum StatusMaster: string
{
    use PunyaOpsi;

    case Aktif = 'aktif';
    // karyawan.is_aktif = false atau akun login dinonaktifkan di Master Data
    case Nonaktif = 'nonaktif';
    // karyawan dihapus di Master Data (GET /karyawan/{id} = 404)
    case Dihapus = 'dihapus';

    public function label(): string
    {
        return match ($this) {
            self::Aktif => 'Aktif',
            self::Nonaktif => 'Nonaktif di Master Data',
            self::Dihapus => 'Dihapus dari Master Data',
        };
    }

    public function aktif(): bool
    {
        return $this === self::Aktif;
    }
}
