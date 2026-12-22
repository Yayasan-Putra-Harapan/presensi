<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/** Keputusan admin atas hasil deteksi; menjadi label data riil untuk pelatihan ulang. */
enum HasilTinjauan: string
{
    use PunyaOpsi;

    case Terkonfirmasi = 'terkonfirmasi';
    case BukanAnomali = 'bukan_anomali';

    public function label(): string
    {
        return match ($this) {
            self::Terkonfirmasi => 'Terkonfirmasi curang',
            self::BukanAnomali => 'Bukan kecurangan',
        };
    }
}
