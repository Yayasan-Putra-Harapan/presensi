<?php

namespace App\Services\MasterData;

use App\Services\MasterData\Data\BangunanMaster;
use App\Services\MasterData\Data\KaryawanMaster;
use App\Services\MasterData\Data\PenggunaMaster;
use App\Services\MasterData\Data\ProfilMaster;
use App\Services\MasterData\Data\UnitMaster;

/**
 * Satu-satunya pintu aplikasi ini ke Master Data (PLAN 7.1). Kode lain tidak boleh memanggil API
 * Master Data langsung, sehingga perubahan kontrak cukup ditangani di implementasi kelas ini.
 *
 * Hanya membaca (GET), kecuali login & pencabutan token login. Implementasi: HttpMasterDataClient
 * (server sungguhan) dan FakeMasterDataClient (fixture JSON).
 */
interface MasterDataClient
{
    /** 'http' atau 'fake', dicatat di riwayat sinkronisasi. */
    public function sumber(): string;

    /**
     * Periksa kredensial lewat POST /auth/login Master Data dan kembalikan akunnya. Token Master Data
     * yang diterbitkan langsung dicabut.
     *
     * @throws KredensialDitolak
     * @throws AkunNonaktif
     * @throws MasterDataTidakTersedia
     */
    public function login(string $login, string $password): PenggunaMaster;

    /**
     * Satu akun (GET /users/{id}, relasi sama dengan respons login). Dipakai login lewat SSO (PLAN 4.6):
     * id_token hanya membawa users.id Master Data, sisanya diambil dari sini. Null bila akun tidak ada (404).
     *
     * @throws MasterDataTidakTersedia
     */
    public function akun(int $id): ?PenggunaMaster;

    /**
     * Semua unit (seluruh halaman GET /units).
     *
     * @return list<UnitMaster>
     *
     * @throws MasterDataTidakTersedia
     */
    public function unit(): array;

    /**
     * Semua pegawai aktif & nonaktif, guru & non-guru (seluruh halaman GET /karyawan?include_guru=1),
     * beserta unit dan roles.
     *
     * @return list<KaryawanMaster>
     *
     * @throws MasterDataTidakTersedia
     */
    public function karyawan(): array;

    /**
     * Satu pegawai (GET /karyawan/{id}); null bila 404 (dihapus di Master Data). Dipakai untuk
     * memastikan pegawai yang hilang dari daftar memang dihapus (PLAN 1.2).
     *
     * @throws MasterDataTidakTersedia
     */
    public function karyawanSatu(int $id): ?KaryawanMaster;

    /**
     * Detail satu pegawai untuk DITAMPILKAN (GET /karyawan/{id}); null bila 404. Tidak disimpan.
     *
     * @throws MasterDataTidakTersedia
     */
    public function profilKaryawan(int $id): ?ProfilMaster;

    /**
     * Semua bangunan (seluruh halaman GET /bangunan), termasuk area GeoJSON.
     *
     * @return list<BangunanMaster>
     *
     * @throws MasterDataTidakTersedia
     */
    public function bangunan(): array;
}
