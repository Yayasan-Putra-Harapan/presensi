<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/**
 * Status kehadiran satu pegawai pada satu sesi di satu tanggal (PLAN 5.3).
 * Yang disimpan di tabel `presensi` hanya TepatWaktu / Terlambat / Hadir; sisanya dihitung
 * StatusKehadiran dari izin, koreksi, dan jam.
 */
enum Kehadiran: string
{
    use PunyaOpsi;

    case TepatWaktu = 'tepat_waktu';
    case Terlambat = 'terlambat';
    case Hadir = 'hadir';
    case DinasLuar = 'dinas_luar';
    case Izin = 'izin';
    case Sakit = 'sakit';
    case Cuti = 'cuti';
    case Alpa = 'alpa';
    case Belum = 'belum';

    public function label(): string
    {
        return match ($this) {
            self::TepatWaktu => 'Tepat waktu',
            self::Terlambat => 'Terlambat',
            self::Hadir => 'Hadir',
            self::DinasLuar => 'Dinas luar',
            self::Izin => 'Izin',
            self::Sakit => 'Sakit',
            self::Cuti => 'Cuti',
            self::Alpa => 'Alpa',
            self::Belum => 'Belum presensi',
        };
    }

    /** Presensi (GPS atau koreksi manual) di lokasi. */
    public function diLokasi(): bool
    {
        return in_array($this, [self::TepatWaktu, self::Terlambat, self::Hadir], true);
    }

    /** Dihitung hadir di rekap: di lokasi atau dinas luar (usulan PLAN 5.3, menunggu konfirmasi SDM). */
    public function dihitungHadir(): bool
    {
        return $this->diLokasi() || $this === self::DinasLuar;
    }

    /** Berhalangan yang dimaafkan (tidak menurunkan persentase). */
    public function berhalangan(): bool
    {
        return in_array($this, [self::Izin, self::Sakit, self::Cuti], true);
    }
}
