<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/** Presensi pegawai hanya datang dan pulang (PLAN 0). Satu pegawai paling banyak satu sesi per jenis per tanggal. */
enum JenisSesi: string
{
    use PunyaOpsi;

    case Datang = 'datang';
    case Pulang = 'pulang';

    public function label(): string
    {
        return match ($this) {
            self::Datang => 'Datang',
            self::Pulang => 'Pulang',
        };
    }
}
