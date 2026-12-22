<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

enum StatusSinkronisasi: string
{
    use PunyaOpsi;

    case Berjalan = 'berjalan';
    case Sukses = 'sukses';
    case Gagal = 'gagal';

    public function label(): string
    {
        return match ($this) {
            self::Berjalan => 'Sedang berjalan',
            self::Sukses => 'Berhasil',
            self::Gagal => 'Gagal',
        };
    }
}
