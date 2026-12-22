<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/** periode = kuota per periode (mis. 12 hari per tahun); pengajuan = batas per pengajuan (mis. 3 hari). */
enum JatahCutiPer: string
{
    use PunyaOpsi;

    case Periode = 'periode';
    case Pengajuan = 'pengajuan';

    public function label(): string
    {
        return match ($this) {
            self::Periode => 'Kuota per periode',
            self::Pengajuan => 'Maksimal per pengajuan',
        };
    }
}
