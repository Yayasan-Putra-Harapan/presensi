<?php

namespace App\Services\Kepegawaian;

use App\Enums\JenisIzin;
use App\Enums\StatusPengajuan;
use App\Exceptions\AksiDitolak;
use App\Models\IzinPegawai;
use App\Models\User;
use App\Services\Akses\CakupanPetugas;
use App\Services\Cuti\HitungHariCuti;
use App\Services\Cuti\SumberKuotaCuti;
use App\Support\Hasil;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Persetujuan izin/cuti/dinas luar (PLAN 5.4–5.6). Siapa yang boleh: CakupanPetugas → PenentuPenyetuju.
 * Cuti: sisa kuota dicek ulang di dalam transaksi yang mengunci baris pegawai, supaya dua persetujuan
 * bersamaan tidak membuat sisa minus (G27). Jumlah hari disimpan saat disetujui.
 */
final class AlurIzinPegawai
{
    public function __construct(
        private readonly SumberKuotaCuti $kuota,
        private readonly CakupanPetugas $cakupan,
    ) {}

    /** @return Hasil<IzinPegawai> */
    public function setujui(User $petugas, IzinPegawai $izin, ?string $catatan = null): Hasil
    {
        $izin->loadMissing(['user', 'jenisCuti']);
        $this->cakupan->pastikanBolehMenyetujui($petugas, $izin->user, $izin->mulai);

        DB::transaction(function () use ($petugas, $izin, $catatan) {
            // Kunci pegawai dulu (urutan kunci tetap), lalu pengajuannya.
            $pemohon = User::query()->whereKey($izin->user_id)->lockForUpdate()->firstOrFail();
            $terkini = IzinPegawai::query()->whereKey($izin->id)->lockForUpdate()->firstOrFail();
            if ($terkini->status !== StatusPengajuan::Diajukan) {
                throw new AksiDitolak("Pengajuan ini sudah {$terkini->status->label()}.");
            }

            $nilai = [
                'status' => StatusPengajuan::Disetujui,
                'diproses_oleh' => $petugas->id,
                'diproses_at' => now(),
                'catatan_proses' => self::catatan($catatan),
            ];

            if ($izin->jenis === JenisIzin::Cuti && $izin->jenisCuti !== null) {
                $rincian = $this->kuota->periksa($pemohon, $izin->jenisCuti, $izin->mulai, $izin->tanggalTerakhir(), $izin, termasukMenunggu: false);
                $nilai['rincian_hari'] = $rincian;
                $nilai['jumlah_hari'] = HitungHariCuti::total($rincian);
            }

            $izin->update($nilai);
        });

        $nama = $izin->jenisCuti->nama ?? $izin->jenis->label();

        return new Hasil("{$nama} {$izin->user->name} {$izin->labelRentang()} disetujui.", $izin->refresh());
    }

    /** @return Hasil<IzinPegawai> */
    public function tolak(User $petugas, IzinPegawai $izin, string $catatan): Hasil
    {
        $izin->loadMissing(['user', 'jenisCuti']);
        $this->cakupan->pastikanBolehMenyetujui($petugas, $izin->user, $izin->mulai);

        DB::transaction(function () use ($petugas, $izin, $catatan) {
            $terkini = IzinPegawai::query()->whereKey($izin->id)->lockForUpdate()->firstOrFail();
            if ($terkini->status !== StatusPengajuan::Diajukan) {
                throw new AksiDitolak("Pengajuan ini sudah {$terkini->status->label()}.");
            }

            $izin->update([
                'status' => StatusPengajuan::Ditolak,
                'diproses_oleh' => $petugas->id,
                'diproses_at' => now(),
                'catatan_proses' => self::catatan($catatan),
            ]);
        });

        $nama = $izin->jenisCuti->nama ?? $izin->jenis->label();

        return new Hasil("{$nama} {$izin->user->name} {$izin->labelRentang()} ditolak.", $izin->refresh());
    }

    /**
     * Persingkat cuti yang sudah disetujui (mis. pegawai masuk lebih cepat), oleh admin/sdm. Jumlah hari
     * dihitung ulang sehingga sisa kuota bertambah.
     *
     * @return Hasil<IzinPegawai>
     */
    public function persingkat(User $petugas, IzinPegawai $izin, string $sampai, ?string $catatan = null): Hasil
    {
        $this->pastikanCutiDisetujuiOlehPengelola($petugas, $izin);

        $baru = CarbonImmutable::createFromFormat('!Y-m-d', $sampai, now()->getTimezone());
        if (! $baru instanceof CarbonImmutable || $baru->lessThan($izin->mulai->startOfDay()) || $baru->greaterThanOrEqualTo($izin->tanggalTerakhir())) {
            throw new AksiDitolak('Tanggal terakhir baru harus di antara tanggal mulai dan sebelum tanggal terakhir yang sekarang ('.$izin->tanggalTerakhir()->translatedFormat('j F Y').').', 422);
        }

        $lama = (int) $izin->jumlah_hari;
        $rincian = $this->kuota->hitungHari($izin->user, $izin->jenisCuti ?? throw new AksiDitolak('Jenis cuti tidak ditemukan.', 422), $izin->mulai, $baru);
        $izin->update([
            'selesai' => $baru->addDay(),
            'rincian_hari' => $rincian,
            'jumlah_hari' => HitungHariCuti::total($rincian),
            'catatan_proses' => trim(($izin->catatan_proses ?? '')."\nDipersingkat oleh {$petugas->name}: ".(self::catatan($catatan) ?? '-')),
        ]);

        return new Hasil("Cuti {$izin->user->name} dipersingkat menjadi {$izin->labelRentang()} ({$lama} → {$izin->jumlah_hari} hari).", $izin);
    }

    /**
     * Hitung ulang jumlah hari cuti yang sudah disetujui (mis. hari libur ditambahkan belakangan).
     *
     * @return Hasil<IzinPegawai>
     */
    public function hitungUlang(User $petugas, IzinPegawai $izin): Hasil
    {
        $this->pastikanCutiDisetujuiOlehPengelola($petugas, $izin);

        $lama = (int) $izin->jumlah_hari;
        $rincian = $this->kuota->hitungHari($izin->user, $izin->jenisCuti ?? throw new AksiDitolak('Jenis cuti tidak ditemukan.', 422), $izin->mulai, $izin->tanggalTerakhir());
        $izin->update(['rincian_hari' => $rincian, 'jumlah_hari' => HitungHariCuti::total($rincian)]);

        return new Hasil($lama === $izin->jumlah_hari
            ? "Jumlah hari cuti {$izin->user->name} tetap {$lama} hari."
            : "Jumlah hari cuti {$izin->user->name} dihitung ulang: {$lama} → {$izin->jumlah_hari} hari.", $izin);
    }

    private function pastikanCutiDisetujuiOlehPengelola(User $petugas, IzinPegawai $izin): void
    {
        $izin->loadMissing(['user', 'jenisCuti']);
        if (! $this->cakupan->pengelola($petugas)) {
            throw AksiDitolak::terlarang('Hanya admin dan bagian SDM yang bisa mengubah cuti yang sudah disetujui.');
        }
        if ($izin->jenis !== JenisIzin::Cuti || $izin->status !== StatusPengajuan::Disetujui) {
            throw new AksiDitolak('Hanya cuti yang sudah disetujui yang bisa dipersingkat atau dihitung ulang.', 422);
        }
    }

    private static function catatan(?string $catatan): ?string
    {
        return $catatan === null || trim($catatan) === '' ? null : trim($catatan);
    }
}
