<?php

namespace App\Services\Presensi;

use App\Enums\JenisSesi;
use App\Enums\Kehadiran;
use App\Enums\StatusPengajuan;
use App\Models\IzinPegawai;
use App\Models\KoreksiKehadiran;
use App\Models\PengajuanKoreksi;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Satu-satunya tempat aturan status kehadiran (PLAN 5.3). Status dihitung, tidak disimpan, jadi izin
 * yang disetujui belakangan langsung mengubah "alpa" menjadi "sakit"/"izin"/"cuti"/"dinas luar".
 *
 * Urutan untuk setiap sesi wajib (sesi tidak wajib & hari libur sudah disaring JadwalSesi):
 *   1. ada koreksi (petugas / pengajuan koreksi disetujui) → status koreksi (penanda manual)
 *   2. ada presensi GPS                                    → tepat_waktu / terlambat (+ menit) / hadir
 *   3. ada izin DISETUJUI yang beririsan dengan jendela    → sakit / izin / cuti / dinas_luar
 *   4. jendela belum tutup                                 → belum (ditandai bila ada pengajuan menunggu)
 *   5. selain itu                                          → alpa
 *
 * "Beririsan" = rentang izin [mulai, selesai) beririsan dengan jendela [buka, tutup) sesi. Contoh:
 * dinas luar 07.00–11.00 menutupi Datang 06.15–07.30, tetapi tidak menutupi Pulang 13.30–16.30.
 */
final class StatusKehadiran
{
    public function __construct(private readonly JadwalSesi $jadwal) {}

    /**
     * Status setiap sesi wajib pegawai dalam rentang tanggal, urut tanggal lalu jam.
     *
     * @return list<CatatanKehadiran>
     */
    public function rentang(User $pengguna, CarbonInterface $dari, CarbonInterface $sampai, ?CarbonInterface $sekarang = null): array
    {
        return $this->rentangBanyak([$pengguna], $dari, $sampai, $sekarang)[$pengguna->id];
    }

    /**
     * Status banyak pegawai sekaligus (pantau & rekap). Presensi, izin, dan koreksi dimuat sekali.
     *
     * @param  iterable<User>  $pengguna
     * @return array<int, list<CatatanKehadiran>> [user_id => catatan urut tanggal lalu jam]
     */
    public function rentangBanyak(iterable $pengguna, CarbonInterface $dari, CarbonInterface $sampai, ?CarbonInterface $sekarang = null): array
    {
        $sekarang ??= now();
        $jadwal = $this->jadwal->untukBanyak($pengguna, $dari, $sampai);

        $id = [];
        $hasil = [];
        foreach ($jadwal as $u => $hari) {
            $hasil[$u] = [];
            if ($hari !== []) {
                $id[] = $u;
            }
        }
        if ($id === []) {
            return $hasil;
        }

        $awal = CarbonImmutable::instance($dari)->startOfDay();
        $akhir = CarbonImmutable::instance($sampai)->startOfDay()->addDay();
        $rentangTanggal = [$awal->format('Y-m-d'), $sampai->format('Y-m-d')];
        $kunci = fn (int $user, string $tanggal, int $sesi) => "{$user}|{$tanggal}|{$sesi}";

        $presensi = Presensi::query()
            ->with('gedung:id,nama')
            ->whereIn('user_id', $id)
            ->whereBetween('tanggal', $rentangTanggal)
            ->get()
            ->keyBy(fn (Presensi $p) => $kunci($p->user_id, $p->tanggal->format('Y-m-d'), $p->sesi_presensi_id));

        $koreksi = KoreksiKehadiran::query()
            ->with('pencatat:id,name')
            ->whereIn('user_id', $id)
            ->whereBetween('tanggal', $rentangTanggal)
            ->get()
            ->keyBy(fn (KoreksiKehadiran $k) => $kunci($k->user_id, $k->tanggal->format('Y-m-d'), $k->sesi_presensi_id));

        $pengajuanKoreksi = PengajuanKoreksi::query()
            ->whereIn('user_id', $id)
            ->where('status', StatusPengajuan::Diajukan)
            ->whereBetween('tanggal', $rentangTanggal)
            ->get()
            ->keyBy(fn (PengajuanKoreksi $p) => $kunci($p->user_id, $p->tanggal->format('Y-m-d'), $p->sesi_presensi_id));

        $izin = IzinPegawai::query()
            ->with('jenisCuti:id,nama')
            ->whereIn('user_id', $id)
            ->whereIn('status', [StatusPengajuan::Diajukan->value, StatusPengajuan::Disetujui->value])
            ->where('mulai', '<', $akhir)
            ->where('selesai', '>', $awal)
            ->orderBy('mulai')
            ->get()
            ->groupBy('user_id');

        foreach ($id as $u) {
            /** @var Collection<int, IzinPegawai> $izinPegawai */
            $izinPegawai = $izin->get($u, new Collection);

            foreach ($jadwal[$u] as $tanggal => $hari) {
                $tgl = CarbonImmutable::parse($tanggal, $sekarang->getTimezone());

                foreach ($hari->sesi as $sesi) {
                    $k = $kunci($u, $tanggal, $sesi->id);
                    $hasil[$u][] = $this->satu($u, $hari, $tgl, $sesi, $sekarang, $koreksi->get($k), $presensi->get($k),
                        $pengajuanKoreksi->get($k), $izinPegawai);
                }
            }
        }

        return $hasil;
    }

    /** @param  Collection<int, IzinPegawai>  $izin */
    private function satu(int $user, JadwalHari $hari, CarbonImmutable $tgl, SesiPresensi $sesi, CarbonInterface $sekarang,
        ?KoreksiKehadiran $koreksi, ?Presensi $presensi, ?PengajuanKoreksi $pengajuan, Collection $izin): CatatanKehadiran
    {
        [$buka, $tutup] = $sesi->jendela($tgl);
        $dasar = ['tanggal' => $hari->tanggal, 'sesi' => $sesi, 'unitId' => $hari->unitId, 'kategori' => $hari->kategori, 'userId' => $user];

        if ($koreksi !== null) {
            return new CatatanKehadiran(...$dasar, status: $koreksi->status, presensi: $presensi, koreksi: $koreksi);
        }

        $disetujui = $izin->first(fn (IzinPegawai $i) => $i->status === StatusPengajuan::Disetujui && self::beririsan($i, $buka, $tutup));

        if ($presensi !== null) {
            $terlambat = $presensi->status === Kehadiran::Terlambat;

            return new CatatanKehadiran(...$dasar, status: $presensi->status, presensi: $presensi,
                izin: $terlambat ? $disetujui : null,
                menitTerlambat: $terlambat ? $sesi->menitTerlambat($presensi->waktu) : 0,
                berizin: $terlambat && $disetujui !== null);
        }

        if ($disetujui !== null) {
            return new CatatanKehadiran(...$dasar, status: $disetujui->jenis->kehadiran(), izin: $disetujui);
        }

        $menunggu = $izin->first(fn (IzinPegawai $i) => $i->status === StatusPengajuan::Diajukan && self::beririsan($i, $buka, $tutup));

        return new CatatanKehadiran(
            ...$dasar,
            status: $sekarang->lessThan($tutup) ? Kehadiran::Belum : Kehadiran::Alpa,
            izin: $menunggu,
            menungguIzin: $menunggu !== null,
            pengajuanKoreksi: $pengajuan,
        );
    }

    public static function beririsan(IzinPegawai $izin, CarbonInterface $buka, CarbonInterface $tutup): bool
    {
        return $izin->mulai->lessThan($tutup) && $izin->selesai->greaterThan($buka);
    }

    /**
     * Ringkasan kehadiran (PLAN 5.3). Status hari = status sesi `datang`; sesi `pulang` dilaporkan
     * terpisah sebagai "pulang tidak tercatat". Rumus usulan (wajib disepakati tertulis, dipakai gaji):
     *
     *   persen = hari hadir (termasuk dinas luar) ÷ (hari wajib − izin − sakit − cuti) × 100
     *
     * "Hari wajib" tidak menghitung sesi yang belum lewat (belum).
     *
     * @param  list<CatatanKehadiran>  $catatan
     * @return array{jumlah: array<string, int>, hari_wajib: int, hadir: int, tepat_waktu: int, terlambat: int, menit_terlambat: int, hadir_tanpa_batas: int, dinas_luar: int, izin: int, sakit: int, cuti: int, alpa: int, belum: int, pulang_tidak_tercatat: int, koreksi_manual: int, persen: float|null}
     */
    public static function ringkas(array $catatan): array
    {
        $jumlah = array_fill_keys(Kehadiran::values(), 0);
        $datang = array_fill_keys(Kehadiran::values(), 0);
        $menit = 0;
        $pulangAlpa = 0;
        $manual = 0;

        foreach ($catatan as $c) {
            $jumlah[$c->status->value]++;
            $manual += $c->koreksi === null ? 0 : 1;

            if ($c->sesi->jenis === JenisSesi::Datang) {
                $datang[$c->status->value]++;
                $menit += $c->menitTerlambat;
            } elseif ($c->status === Kehadiran::Alpa) {
                $pulangAlpa++;
            }
        }

        $hariWajib = array_sum($datang) - $datang[Kehadiran::Belum->value];
        $hadir = $datang[Kehadiran::TepatWaktu->value] + $datang[Kehadiran::Terlambat->value]
            + $datang[Kehadiran::Hadir->value] + $datang[Kehadiran::DinasLuar->value];
        $penyebut = $hariWajib - $datang[Kehadiran::Izin->value] - $datang[Kehadiran::Sakit->value] - $datang[Kehadiran::Cuti->value];

        return [
            'jumlah' => $jumlah,
            'hari_wajib' => $hariWajib,
            'hadir' => $hadir,
            'tepat_waktu' => $datang[Kehadiran::TepatWaktu->value],
            'terlambat' => $datang[Kehadiran::Terlambat->value],
            'menit_terlambat' => $menit,
            'hadir_tanpa_batas' => $datang[Kehadiran::Hadir->value],
            'dinas_luar' => $datang[Kehadiran::DinasLuar->value],
            'izin' => $datang[Kehadiran::Izin->value],
            'sakit' => $datang[Kehadiran::Sakit->value],
            'cuti' => $datang[Kehadiran::Cuti->value],
            'alpa' => $datang[Kehadiran::Alpa->value],
            'belum' => $datang[Kehadiran::Belum->value],
            'pulang_tidak_tercatat' => $pulangAlpa,
            'koreksi_manual' => $manual,
            'persen' => $penyebut > 0 ? round($hadir / $penyebut * 100, 1) : null,
        ];
    }
}
