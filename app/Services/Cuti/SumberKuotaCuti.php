<?php

namespace App\Services\Cuti;

use App\Exceptions\AksiDitolak;
use App\Models\IzinPegawai;
use App\Models\JenisCuti;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * MODUL SEMENTARA, lihat PLAN 5.6 & 7.5. Satu-satunya pintu kode presensi ke kuota cuti. Kode di luar
 * App\Services\Cuti tidak boleh membaca tabel jenis_cuti / penyesuaian_kuota_cuti langsung, supaya
 * kuota cuti bisa dipindah ke aplikasi lain cukup dengan mengganti implementasinya (mis.
 * KuotaCutiDariApi) di AppServiceProvider.
 *
 *   jatah    = jenis.jatah (bila berhak) + Σ penyesuaian
 *   terpakai = Σ hari cuti DISETUJUI pada periode itu
 *   menunggu = Σ hari cuti yang masih DIAJUKAN
 *   sisa     = jatah − terpakai − menunggu
 */
interface SumberKuotaCuti
{
    /**
     * Jenis cuti aktif yang bisa diajukan pegawai (berhak menurut status kepegawaian & masa kerja).
     *
     * @return list<array{id: int, kode: string, nama: string, jatah: int|null, jatah_per: string, satuan: string, satuan_label: string, wajib_bukti: bool, berhak: bool, alasan: string|null, keterangan: string|null}>
     */
    public function jenisUntuk(User $pegawai, ?CarbonInterface $tanggal = null): array;

    /**
     * Kuota setiap jenis berkuota untuk satu periode (bawaan periode sekarang).
     *
     * @return list<array{jenis_cuti_id: int, kode: string, nama: string, periode: int, periode_label: string, berhak: bool, alasan: string|null, jatah_dasar: int, penyesuaian: int, jatah: int, terpakai: int, menunggu: int, sisa: int}>
     */
    public function ringkasan(User $pegawai, ?int $periode = null): array;

    /**
     * ringkasan() untuk banyak pegawai sekaligus (rekap, API integrasi, halaman Kuota Cuti).
     *
     * @param  iterable<User>  $pegawai
     * @return array<int, list<array{jenis_cuti_id: int, kode: string, nama: string, periode: int, periode_label: string, berhak: bool, alasan: string|null, jatah_dasar: int, penyesuaian: int, jatah: int, terpakai: int, menunggu: int, sisa: int}>>
     */
    public function ringkasanBanyak(iterable $pegawai, int $periode): array;

    /**
     * Periksa pengajuan cuti: jenis aktif, berhak, rentang berisi hari cuti, tidak melebihi batas per
     * pengajuan, dan sisa kuota cukup di setiap periode yang dilewati.
     *
     * @param  CarbonInterface  $sampai  tanggal terakhir (inklusif)
     * @param  IzinPegawai|null  $kecuali  pengajuan yang sedang diubah/disetujui (tidak dihitung dua kali)
     * @param  bool  $termasukMenunggu  saat diajukan: pengajuan lain yang menunggu ikut mengurangi sisa;
     *                                  saat disetujui: hanya yang sudah disetujui
     * @return array<int, int> rincian hari per periode (periode => hari)
     *
     * @throws AksiDitolak
     */
    public function periksa(User $pegawai, JenisCuti $jenis, CarbonInterface $mulai, CarbonInterface $sampai, ?IzinPegawai $kecuali = null, bool $termasukMenunggu = true): array;

    /**
     * Hitung hari cuti tanpa memeriksa kuota (persingkat / hitung ulang oleh sdm).
     *
     * @return array<int, int>
     */
    public function hitungHari(User $pegawai, JenisCuti $jenis, CarbonInterface $mulai, CarbonInterface $sampai): array;
}
