<?php

namespace App\Services\MasterData;

use App\Enums\KategoriPegawai;
use App\Enums\StatusMaster;
use App\Services\MasterData\Data\KaryawanMaster;

/**
 * Aturan menerjemahkan pegawai Master Data menjadi pegawai cermin (PLAN 3.1 & 1.3). Dipakai sinkronisasi
 * dan login, jadi hasilnya selalu sama:
 *  - kategori presensi: guru bila salah satu perannya `guru`, selain itu karyawan (sama dengan SiBoard);
 *  - peran turunan kepala_unit (`kepala_sekolah`) dan pimpinan (`ketua_yayasan`) dibaca dari
 *    peran_master saat dibutuhkan, tidak disimpan terpisah;
 *  - status aktif;
 *  - kolom yang disalin: hanya untuk mencari, memfilter, mengurutkan, atau logika.
 */
final class PemetaanPegawai
{
    public const PERAN_GURU = 'guru';

    public const PERAN_KEPALA_SEKOLAH = 'kepala_sekolah';

    public const PERAN_KETUA_YAYASAN = 'ketua_yayasan';

    public function kategori(KaryawanMaster $k): KategoriPegawai
    {
        return in_array(self::PERAN_GURU, $k->peranDaftar, true) ? KategoriPegawai::Guru : KategoriPegawai::Karyawan;
    }

    /** Nonaktif bila karyawan dinonaktifkan, atau (saat login) akun loginnya dinonaktifkan. */
    public function status(KaryawanMaster $k, bool $akunAktif = true): StatusMaster
    {
        return $k->aktif && $akunAktif ? StatusMaster::Aktif : StatusMaster::Nonaktif;
    }

    /**
     * Kolom cermin. Unit diisi pemanggil (butuh id unit lokal).
     *
     * @return array<string, mixed>
     */
    public function atribut(KaryawanMaster $k): array
    {
        return [
            'master_karyawan_id' => $k->id,
            'name' => $k->nama,
            'nomor_induk' => $k->nomorInduk(),
            'peran_master' => $k->peranDaftar,
            'kategori' => $this->kategori($k),
            'status_kepegawaian' => $k->statusKepegawaian,
            'tanggal_masuk' => $k->tanggalMasuk,
        ];
    }

    /** Label peran Master Data untuk tampilan, mis. kepala_sekolah → "Kepala Sekolah". */
    public static function labelPeran(string $peran): string
    {
        return ucwords(str_replace('_', ' ', $peran));
    }
}
