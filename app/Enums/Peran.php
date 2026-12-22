<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/**
 * Semua peran yang menentukan menu & cakupan data (PLAN 3.2). Satu orang bisa punya beberapa peran
 * sekaligus; hak aksesnya digabung. Dihitung CakupanPetugas, tidak disimpan.
 *
 *   admin, sdm      : users.role (diatur admin aplikasi ini)
 *   pimpinan        : peran Master Data `ketua_yayasan`
 *   kepala_unit     : peran Master Data `kepala_sekolah` (unitnya sendiri)
 *   penyetuju       : ditunjuk di Pengaturan → Penyetuju (modul sementara, PLAN 5.5)
 *   pegawai         : guru/karyawan dari Master Data yang wajib presensi
 */
enum Peran: string
{
    use PunyaOpsi;

    case Admin = 'admin';
    case Sdm = 'sdm';
    case Pimpinan = 'pimpinan';
    case Penyetuju = 'penyetuju';
    case KepalaUnit = 'kepala_unit';
    case Pegawai = 'pegawai';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Sdm => 'SDM / Kepegawaian',
            self::Pimpinan => 'Pimpinan Yayasan',
            self::Penyetuju => 'Penyetuju Unit',
            self::KepalaUnit => 'Kepala Unit',
            self::Pegawai => 'Pegawai',
        };
    }
}
