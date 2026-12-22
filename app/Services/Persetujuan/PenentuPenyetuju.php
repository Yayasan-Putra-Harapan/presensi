<?php

namespace App\Services\Persetujuan;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * MODUL SEMENTARA, lihat PLAN 5.5 & 7.5. Siapa yang menyetujui izin, cuti, dinas luar, dan pengajuan
 * koreksi seorang pegawai. Kode presensi hanya boleh memakai interface ini (bukan tabel penyetuju_unit),
 * supaya penunjukan penyetuju bisa dipindah ke aplikasi lain cukup dengan mengganti implementasinya
 * (mis. PenyetujuDariApi) di AppServiceProvider.
 *
 * Penyetuju untuk pegawai u dari unit X (unit pada tanggal mulai pengajuan), berurutan:
 *   1. penyetuju yang ditunjuk untuk unit X, selain u sendiri
 *   2. bila kosong: pegawai unit X yang berperan kepala_sekolah di Master Data, selain u
 *   3. bila masih kosong: sdm dan pimpinan (ketua_yayasan)
 *   admin dan sdm selalu boleh memproses semua pengajuan; tidak ada yang menyetujui pengajuannya sendiri.
 */
interface PenentuPenyetuju
{
    public const TINGKAT_DITUNJUK = 'ditunjuk';

    public const TINGKAT_KEPALA_SEKOLAH = 'kepala_sekolah';

    public const TINGKAT_CADANGAN = 'cadangan';

    /**
     * Penyetuju yang berlaku untuk pengajuan pegawai itu (dihitung saat ini, tidak disimpan di pengajuan).
     *
     * @return array{tingkat: string, unit_id: int|null, penyetuju: Collection<int, User>}
     */
    public function penyetujuUntuk(User $pemohon, CarbonInterface $tanggal): array;

    public function bolehMenyetujui(User $petugas, User $pemohon, CarbonInterface $tanggal): bool;

    /**
     * Unit yang petugas ini berperan sebagai penyetujunya (tingkat 1, atau tingkat 2 bila unit belum
     * punya penyetuju yang ditunjuk). Dipakai untuk cakupan Pantau, Rekap, dan koreksi langsung.
     *
     * @return list<int>
     */
    public function unitYangDisetujui(User $petugas): array;

    /** Petugas ditunjuk sebagai penyetuju di setidaknya satu unit. */
    public function ditunjuk(User $petugas): bool;
}
