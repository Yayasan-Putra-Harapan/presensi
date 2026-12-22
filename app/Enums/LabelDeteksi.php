<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/** Keluaran ml-service per (pengguna, minggu). */
enum LabelDeteksi: string
{
    use PunyaOpsi;

    case Normal = 'normal';
    case Anomali = 'anomali';
    case DataKurang = 'data_kurang';

    public function label(): string
    {
        return match ($this) {
            self::Normal => 'Normal',
            self::Anomali => 'Anomali',
            self::DataKurang => 'Data kurang',
        };
    }
}
