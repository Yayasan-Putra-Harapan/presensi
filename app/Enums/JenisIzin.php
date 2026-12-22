<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/**
 * Jenis pengajuan tidak hadir pegawai (PLAN 5.4). Izin, sakit, dan dinas luar berupa rentang tanggal +
 * jam (setengah hari otomatis benar); cuti selalu hari penuh karena dihitung ke kuota.
 */
enum JenisIzin: string
{
    use PunyaOpsi;

    case Sakit = 'sakit';
    case Izin = 'izin';
    case Cuti = 'cuti';
    case DinasLuar = 'dinas_luar';

    public function label(): string
    {
        return match ($this) {
            self::Sakit => 'Sakit',
            self::Izin => 'Izin',
            self::Cuti => 'Cuti',
            self::DinasLuar => 'Dinas luar',
        };
    }

    /** Status sesi yang ditutupi pengajuan ini setelah disetujui. */
    public function kehadiran(): Kehadiran
    {
        return match ($this) {
            self::Sakit => Kehadiran::Sakit,
            self::Izin => Kehadiran::Izin,
            self::Cuti => Kehadiran::Cuti,
            self::DinasLuar => Kehadiran::DinasLuar,
        };
    }

    /** Cuti dihitung per hari penuh; jenis lain memakai jam. */
    public function hariPenuh(): bool
    {
        return $this === self::Cuti;
    }
}
