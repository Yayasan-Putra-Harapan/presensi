<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/**
 * Kategori presensi pegawai, diturunkan dari peran Master Data (PLAN 3.1): guru bila salah satu
 * perannya `guru`, selain itu karyawan. Jam kerja (sesi) bisa dibedakan per kategori.
 */
enum KategoriPegawai: string
{
    use PunyaOpsi;

    case Guru = 'guru';
    case Karyawan = 'karyawan';

    public function label(): string
    {
        return match ($this) {
            self::Guru => 'Guru',
            self::Karyawan => 'Karyawan',
        };
    }
}
