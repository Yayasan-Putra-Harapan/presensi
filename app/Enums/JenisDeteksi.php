<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

enum JenisDeteksi: string
{
    use PunyaOpsi;

    case FakeGps = 'fake_gps';
    case TitipAbsen = 'titip_absen';

    public function label(): string
    {
        return match ($this) {
            self::FakeGps => 'Fake GPS (isolation forest)',
            self::TitipAbsen => 'Titip absen (aturan)',
        };
    }
}
