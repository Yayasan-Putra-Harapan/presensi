<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/** Alur izin/cuti/dinas luar dan pengajuan koreksi: diajukan → disetujui / ditolak / dibatalkan pemohon. */
enum StatusPengajuan: string
{
    use PunyaOpsi;

    case Diajukan = 'diajukan';
    case Disetujui = 'disetujui';
    case Ditolak = 'ditolak';
    case Dibatalkan = 'dibatalkan';

    public function label(): string
    {
        return match ($this) {
            self::Diajukan => 'Menunggu persetujuan',
            self::Disetujui => 'Disetujui',
            self::Ditolak => 'Ditolak',
            self::Dibatalkan => 'Dibatalkan',
        };
    }

    public function selesai(): bool
    {
        return $this !== self::Diajukan;
    }
}
