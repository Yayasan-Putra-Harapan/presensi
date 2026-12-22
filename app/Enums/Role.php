<?php

namespace App\Enums;

use App\Enums\Concerns\PunyaOpsi;

/**
 * Hak akses yang diatur DI APLIKASI INI (kolom users.role, NULL = pegawai biasa), PLAN 3.1:
 *  - admin : IT yayasan. Mengatur pengguna, gedung, lokasi sah, sinkronisasi.
 *  - sdm   : bagian kepegawaian/keuangan yayasan. Melihat & memproses semua unit.
 *
 * Kepala unit dan pimpinan TIDAK disimpan di sini: dihitung dari peran Master Data (users.peran_master)
 * setiap kali dibutuhkan, sehingga selalu mengikuti Master Data. Penyetuju unit ditunjuk lewat menu
 * Pengaturan → Penyetuju (modul sementara). Lihat enum Peran untuk daftar lengkapnya.
 */
enum Role: string
{
    use PunyaOpsi;

    case Admin = 'admin';
    case Sdm = 'sdm';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Sdm => 'SDM / Kepegawaian',
        };
    }
}
