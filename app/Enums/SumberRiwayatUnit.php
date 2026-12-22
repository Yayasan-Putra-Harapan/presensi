<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/** Asal satu baris riwayat_unit_pegawai. */
enum SumberRiwayatUnit: string
{
    use PunyaOpsi;

    case Sinkron = 'sinkron';
    case Login = 'login';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Sinkron => 'Sinkronisasi Master Data',
            self::Login => 'Login pertama',
            self::Admin => 'Diubah admin',
        };
    }
}
