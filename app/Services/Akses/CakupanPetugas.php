<?php

namespace App\Services\Akses;

use App\Enums\Peran;
use App\Enums\Role;
use App\Exceptions\AksiDitolak;
use App\Models\User;
use App\Services\Kepegawaian\RiwayatUnit;
use App\Services\Persetujuan\PenentuPenyetuju;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * SATU-SATUNYA tempat aturan "siapa boleh melihat/menyetujui/mengoreksi siapa" (PLAN 3.2), dipakai Web
 * dan API. Frontend hanya memakai `can` untuk menyembunyikan menu.
 *
 *   admin, sdm   : semua unit, memproses semua pengajuan, koreksi tanpa batas hari
 *   pimpinan     : melihat semua unit; menyetujui sebagai cadangan (PenentuPenyetuju tingkat 3)
 *   penyetuju    : unit yang disetujuinya; menyetujui, koreksi langsung s.d. H+n
 *   kepala_unit  : unitnya sendiri; menjadi penyetuju bila unit belum punya penyetuju yang ditunjuk
 *   pegawai      : dirinya sendiri
 */
final class CakupanPetugas
{
    public function __construct(
        private readonly PenentuPenyetuju $penyetuju,
        private readonly RiwayatUnit $riwayat,
    ) {}

    /** @return list<Peran> */
    public function peran(User $u): array
    {
        $peran = [];
        if ($u->punyaRole(Role::Admin)) {
            $peran[] = Peran::Admin;
        }
        if ($u->punyaRole(Role::Sdm)) {
            $peran[] = Peran::Sdm;
        }
        if ($u->pimpinan()) {
            $peran[] = Peran::Pimpinan;
        }
        if ($u->is_active && $this->penyetuju->ditunjuk($u)) {
            $peran[] = Peran::Penyetuju;
        }
        if ($u->kepalaUnit()) {
            $peran[] = Peran::KepalaUnit;
        }
        if ($u->wajibPresensi()) {
            $peran[] = Peran::Pegawai;
        }

        return $peran;
    }

    /** Admin & sdm: mengelola pengaturan dan memproses semua pengajuan. */
    public function pengelola(User $u): bool
    {
        return $u->is_active && $u->punyaRole(Role::Admin, Role::Sdm);
    }

    /** Melihat semua unit (admin, sdm, pimpinan). */
    public function semuaUnit(User $u): bool
    {
        return $this->pengelola($u) || $u->pimpinan();
    }

    /**
     * Unit yang boleh dilihat di Pantau, Rekap, dan Kuota Cuti; null = semua unit.
     *
     * @return list<int>|null
     */
    public function unitTerlihat(User $u): ?array
    {
        if ($this->semuaUnit($u)) {
            return null;
        }

        $unit = $this->penyetuju->unitYangDisetujui($u);
        if ($u->kepalaUnit() && $u->unit_id !== null) {
            $unit[] = $u->unit_id;
        }

        return array_values(array_unique($unit));
    }

    /** Boleh membuka Pantau & Rekap (punya setidaknya satu unit). */
    public function bolehPantau(User $u): bool
    {
        $unit = $this->unitTerlihat($u);

        return $unit === null || $unit !== [];
    }

    public function bolehMelihatUnit(User $u, ?int $unitId): bool
    {
        $unit = $this->unitTerlihat($u);

        return $unit === null || ($unitId !== null && in_array($unitId, $unit, true));
    }

    /** Menu Persetujuan: siapa pun yang mungkin menyetujui sesuatu. */
    public function bolehMembukaPersetujuan(User $u): bool
    {
        return $this->semuaUnit($u) || $this->penyetuju->unitYangDisetujui($u) !== [];
    }

    public function bolehMenyetujui(User $petugas, User $pemohon, CarbonInterface $tanggal): bool
    {
        return $this->penyetuju->bolehMenyetujui($petugas, $pemohon, $tanggal);
    }

    /** @throws AksiDitolak */
    public function pastikanBolehMenyetujui(User $petugas, User $pemohon, CarbonInterface $tanggal): void
    {
        if ($petugas->id === $pemohon->id) {
            throw AksiDitolak::terlarang('Anda tidak dapat memproses pengajuan Anda sendiri.');
        }

        if (! $this->bolehMenyetujui($petugas, $pemohon, $tanggal)) {
            throw AksiDitolak::terlarang("Anda bukan penyetuju pengajuan {$pemohon->name}.");
        }
    }

    /** Admin & sdm tidak dibatasi H+n saat mengoreksi atau menerima izin susulan. */
    public function tanpaBatasHari(User $u): bool
    {
        return $this->pengelola($u);
    }

    public static function batasHari(): int
    {
        return max(0, (int) config('presensi.batas_koreksi_hari', 2));
    }

    /** Tanggal paling awal yang masih boleh dikoreksi / diajukan susulan (H+n). */
    public static function batasTanggal(?CarbonInterface $sekarang = null): CarbonImmutable
    {
        return CarbonImmutable::instance($sekarang ?? now())->startOfDay()->subDays(self::batasHari());
    }

    /**
     * Koreksi langsung (PLAN 5.7): admin/sdm tanpa batas; penyetuju unit untuk pegawai unit yang
     * disetujuinya (unit pada tanggal itu) s.d. H+n, kecuali dirinya sendiri.
     *
     * @throws AksiDitolak
     */
    public function pastikanBolehKoreksi(User $petugas, User $target, CarbonInterface $tanggal): void
    {
        $this->periksaKoreksi($petugas, $target, $tanggal, fn () => $this->riwayat->pada($target, $tanggal)?->unit_id);
    }

    /**
     * Sama dengan bolehKoreksi(), untuk daftar (Pantau, Rekap) yang sudah tahu unit pegawai pada
     * tanggal itu, supaya tidak membaca riwayat unit per baris.
     */
    public function bolehKoreksiDiUnit(User $petugas, User $target, ?int $unitPadaTanggal, CarbonInterface $tanggal): bool
    {
        try {
            $this->periksaKoreksi($petugas, $target, $tanggal, fn () => $unitPadaTanggal);

            return true;
        } catch (AksiDitolak) {
            return false;
        }
    }

    /**
     * @param  \Closure(): ?int  $unitPadaTanggal
     *
     * @throws AksiDitolak
     */
    private function periksaKoreksi(User $petugas, User $target, CarbonInterface $tanggal, \Closure $unitPadaTanggal): void
    {
        if ($tanggal->greaterThan(now()->startOfDay())) {
            throw new AksiDitolak('Tidak bisa mengoreksi kehadiran untuk tanggal yang belum tiba.', 422);
        }

        if ($this->pengelola($petugas)) {
            return;
        }

        if ($petugas->id === $target->id) {
            throw AksiDitolak::terlarang('Anda tidak dapat mengoreksi kehadiran Anda sendiri. Ajukan koreksi lewat menu Koreksi.');
        }

        $unit = $unitPadaTanggal();
        if ($unit === null || ! in_array($unit, $this->penyetuju->unitYangDisetujui($petugas), true)) {
            throw AksiDitolak::terlarang("{$target->name} bukan pegawai unit yang Anda setujui.");
        }

        $batas = self::batasTanggal();
        if ($tanggal->lessThan($batas)) {
            throw AksiDitolak::terlarang('Koreksi paling lambat H+'.self::batasHari().' (sejak '.$batas->translatedFormat('j F Y').'). Untuk tanggal sebelumnya, hubungi bagian SDM.');
        }
    }

    public function bolehKoreksi(User $petugas, User $target, CarbonInterface $tanggal): bool
    {
        try {
            $this->pastikanBolehKoreksi($petugas, $target, $tanggal);

            return true;
        } catch (AksiDitolak) {
            return false;
        }
    }
}
