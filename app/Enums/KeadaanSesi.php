<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/** Keadaan jendela sesi presensi pada suatu saat (dihitung, tidak disimpan). */
enum KeadaanSesi: string
{
    use PunyaOpsi;

    case BelumDibuka = 'belum_dibuka';
    case Dibuka = 'dibuka';
    case Ditutup = 'ditutup';

    public function label(): string
    {
        return match ($this) {
            self::BelumDibuka => 'Belum dibuka',
            self::Dibuka => 'Sedang dibuka',
            self::Ditutup => 'Sudah ditutup',
        };
    }
}
