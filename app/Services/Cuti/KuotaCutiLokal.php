<?php

namespace App\Services\Cuti;

use App\Enums\JatahCutiPer;
use App\Enums\JenisIzin;
use App\Enums\StatusPengajuan;
use App\Exceptions\AksiDitolak;
use App\Models\IzinPegawai;
use App\Models\JenisCuti;
use App\Models\PenyesuaianKuotaCuti;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * MODUL SEMENTARA, lihat PLAN 5.6 & 7.5. Implementasi SumberKuotaCuti dari tabel `jenis_cuti`,
 * `penyesuaian_kuota_cuti`, dan cuti di `izin_pegawai`. Sisa tidak disimpan: dihitung dari jatah,
 * penyesuaian, dan rincian hari cuti yang disimpan saat diajukan/disetujui.
 *
 * Pegawai tanpa tanggal_masuk di Master Data dianggap memenuhi syarat masa kerja (tidak bisa diperiksa);
 * pegawai tanpa status kepegawaian tidak berhak atas jenis yang membatasi status.
 */
final class KuotaCutiLokal implements SumberKuotaCuti
{
    public function __construct(private readonly HitungHariCuti $hitung) {}

    public function jenisUntuk(User $pegawai, ?CarbonInterface $tanggal = null): array
    {
        $tanggal ??= now();
        $hasil = [];

        foreach (JenisCuti::query()->aktif()->urut()->get() as $jenis) {
            if (! self::statusBerhak($pegawai, $jenis)) {
                continue; // mis. honorer untuk cuti khusus pegawai tetap: tidak ditampilkan (G26)
            }
            $alasan = self::alasanTidakBerhak($pegawai, $jenis, $tanggal);

            $hasil[] = [
                'id' => $jenis->id,
                'kode' => $jenis->kode,
                'nama' => $jenis->nama,
                'jatah' => $jenis->jatah,
                'jatah_per' => $jenis->jatah_per->value,
                'satuan' => $jenis->satuan->value,
                'satuan_label' => $jenis->satuan->label(),
                'wajib_bukti' => $jenis->wajib_bukti,
                'berhak' => $alasan === null,
                'alasan' => $alasan,
                'keterangan' => $jenis->keterangan,
            ];
        }

        return $hasil;
    }

    public function ringkasan(User $pegawai, ?int $periode = null): array
    {
        return $this->hitungBanyak([$pegawai], $periode ?? PeriodeCuti::sekarang())[$pegawai->id] ?? [];
    }

    public function ringkasanBanyak(iterable $pegawai, int $periode): array
    {
        return $this->hitungBanyak($pegawai, $periode);
    }

    /**
     * Kuota banyak pegawai sekaligus (halaman Kuota Cuti, API integrasi). Dimuat sekali per tabel.
     *
     * @param  iterable<User>  $pegawai
     * @return array<int, list<array{jenis_cuti_id: int, kode: string, nama: string, periode: int, periode_label: string, berhak: bool, alasan: string|null, jatah_dasar: int, penyesuaian: int, jatah: int, terpakai: int, menunggu: int, sisa: int}>>
     */
    public function hitungBanyak(iterable $pegawai, int $periode): array
    {
        $daftar = [];
        foreach ($pegawai as $u) {
            $daftar[$u->id] = $u;
        }
        $jenis = self::jenisBerkuota();
        if ($daftar === [] || $jenis->isEmpty()) {
            return array_map(fn () => [], $daftar);
        }

        [$awal, $akhir] = PeriodeCuti::rentang($periode);
        $acuan = CarbonImmutable::instance(now())->startOfDay();
        $acuan = $acuan->lessThan($awal) ? $awal : ($acuan->greaterThan($akhir) ? $akhir : $acuan);
        $id = array_keys($daftar);

        $penyesuaian = PenyesuaianKuotaCuti::query()
            ->whereIn('user_id', $id)
            ->where('periode', $periode)
            ->selectRaw('user_id, jenis_cuti_id, SUM(jumlah) AS total')
            ->groupBy('user_id', 'jenis_cuti_id')
            ->get()
            ->mapWithKeys(fn (PenyesuaianKuotaCuti $p) => ["{$p->user_id}|{$p->jenis_cuti_id}" => (int) $p->getAttribute('total')]);

        $terpakai = [];
        $menunggu = [];
        foreach ($this->cutiDalamPeriode($id, $jenis->modelKeys(), $periode) as $c) {
            $k = "{$c->user_id}|{$c->jenis_cuti_id}";
            $hari = $c->rincian_hari[$periode] ?? 0;
            if ($c->status === StatusPengajuan::Disetujui) {
                $terpakai[$k] = ($terpakai[$k] ?? 0) + $hari;
            } else {
                $menunggu[$k] = ($menunggu[$k] ?? 0) + $hari;
            }
        }

        $hasil = [];
        foreach ($daftar as $uid => $u) {
            $hasil[$uid] = [];
            foreach ($jenis as $j) {
                if (! self::statusBerhak($u, $j)) {
                    continue;
                }
                $k = "{$uid}|{$j->id}";
                $alasan = self::alasanTidakBerhak($u, $j, $acuan);
                $dasar = $alasan === null ? (int) $j->jatah : 0;
                $tambah = $penyesuaian[$k] ?? 0;
                $pakai = $terpakai[$k] ?? 0;
                $tunggu = $menunggu[$k] ?? 0;

                $hasil[$uid][] = [
                    'jenis_cuti_id' => $j->id,
                    'kode' => $j->kode,
                    'nama' => $j->nama,
                    'periode' => $periode,
                    'periode_label' => PeriodeCuti::label($periode),
                    'berhak' => $alasan === null,
                    'alasan' => $alasan,
                    'jatah_dasar' => $dasar,
                    'penyesuaian' => $tambah,
                    'jatah' => $dasar + $tambah,
                    'terpakai' => $pakai,
                    'menunggu' => $tunggu,
                    'sisa' => $dasar + $tambah - $pakai - $tunggu,
                ];
            }
        }

        return $hasil;
    }

    public function periksa(User $pegawai, JenisCuti $jenis, CarbonInterface $mulai, CarbonInterface $sampai, ?IzinPegawai $kecuali = null, bool $termasukMenunggu = true): array
    {
        if (! $jenis->is_active) {
            throw new AksiDitolak("{$jenis->nama} sudah tidak aktif.", 422);
        }
        if (! self::statusBerhak($pegawai, $jenis)) {
            throw new AksiDitolak("{$jenis->nama} hanya untuk pegawai berstatus ".implode(', ', $jenis->status_kepegawaian ?? []).'.', 422);
        }
        $alasan = self::alasanTidakBerhak($pegawai, $jenis, $mulai);
        if ($alasan !== null) {
            throw new AksiDitolak($alasan, 422);
        }

        $rincian = $this->hitung->rincian($pegawai, $jenis, $mulai, $sampai);
        $total = HitungHariCuti::total($rincian);
        $satuan = mb_strtolower($jenis->satuan->label());

        if ($total === 0) {
            throw new AksiDitolak("Rentang itu tidak berisi {$satuan} Anda (akhir pekan atau hari libur unit). Periksa tanggalnya.", 422);
        }

        if ($jenis->jatah !== null && $jenis->jatah_per === JatahCutiPer::Pengajuan && $total > $jenis->jatah) {
            throw new AksiDitolak("{$jenis->nama} paling lama {$jenis->jatah} {$satuan} per pengajuan; pengajuan ini {$total} {$satuan}.", 422);
        }

        if ($jenis->berkuota()) {
            foreach ($rincian as $periode => $hari) {
                $sisa = $this->sisa($pegawai, $jenis, $periode, $kecuali, $termasukMenunggu);
                if ($sisa < $hari) {
                    $label = count($rincian) > 1 ? ' periode '.PeriodeCuti::label($periode) : '';
                    throw new AksiDitolak(
                        'Sisa '.mb_strtolower($jenis->nama)." Anda{$label} ".max(0, $sisa)." hari, pengajuan ini {$hari} {$satuan}."
                        .($termasukMenunggu ? ' Pengajuan cuti yang masih menunggu ikut mengurangi sisa.' : ''),
                        422,
                    );
                }
            }
        }

        return $rincian;
    }

    public function hitungHari(User $pegawai, JenisCuti $jenis, CarbonInterface $mulai, CarbonInterface $sampai): array
    {
        return $this->hitung->rincian($pegawai, $jenis, $mulai, $sampai);
    }

    /** Sisa satu jenis pada satu periode, tanpa pengajuan $kecuali. */
    private function sisa(User $pegawai, JenisCuti $jenis, int $periode, ?IzinPegawai $kecuali, bool $termasukMenunggu): int
    {
        $jatah = (int) $jenis->jatah + (int) PenyesuaianKuotaCuti::query()
            ->where('user_id', $pegawai->id)
            ->where('jenis_cuti_id', $jenis->id)
            ->where('periode', $periode)
            ->sum('jumlah');

        $dipakai = 0;
        foreach ($this->cutiDalamPeriode([$pegawai->id], [$jenis->id], $periode) as $c) {
            if ($kecuali !== null && $c->id === $kecuali->id) {
                continue;
            }
            if ($c->status === StatusPengajuan::Disetujui || $termasukMenunggu) {
                $dipakai += $c->rincian_hari[$periode] ?? 0;
            }
        }

        return $jatah - $dipakai;
    }

    /**
     * Cuti diajukan/disetujui yang beririsan dengan periode itu.
     *
     * @param  list<int>  $userId
     * @param  array<int, mixed>  $jenisId
     * @return Collection<int, IzinPegawai>
     */
    private function cutiDalamPeriode(array $userId, array $jenisId, int $periode): Collection
    {
        [$awal, $akhir] = PeriodeCuti::rentang($periode);

        return IzinPegawai::query()
            ->where('jenis', JenisIzin::Cuti->value)
            ->whereIn('user_id', $userId)
            ->whereIn('jenis_cuti_id', $jenisId)
            ->whereIn('status', [StatusPengajuan::Diajukan->value, StatusPengajuan::Disetujui->value])
            ->where('mulai', '<', $akhir->addDay())
            ->where('selesai', '>', $awal)
            ->get(['id', 'user_id', 'jenis_cuti_id', 'status', 'rincian_hari']);
    }

    /** @return Collection<int, JenisCuti> */
    public static function jenisBerkuota(): Collection
    {
        return JenisCuti::query()->aktif()->urut()->get()->filter(fn (JenisCuti $j) => $j->berkuota())->values();
    }

    public static function statusBerhak(User $pegawai, JenisCuti $jenis): bool
    {
        $status = $jenis->status_kepegawaian;
        if ($status === null || $status === []) {
            return true;
        }

        return $pegawai->status_kepegawaian !== null && in_array(mb_strtolower($pegawai->status_kepegawaian), array_map('mb_strtolower', $status), true);
    }

    /** Alasan belum berhak karena masa kerja pada tanggal itu; null = berhak. */
    public static function alasanTidakBerhak(User $pegawai, JenisCuti $jenis, CarbonInterface $tanggal): ?string
    {
        if ($jenis->masa_kerja_min_bulan <= 0 || $pegawai->tanggal_masuk === null) {
            return null;
        }

        $tersedia = $pegawai->tanggal_masuk->addMonthsNoOverflow($jenis->masa_kerja_min_bulan);
        if ($tanggal->format('Y-m-d') >= $tersedia->format('Y-m-d')) {
            return null;
        }

        return "{$jenis->nama} tersedia setelah masa kerja {$jenis->masa_kerja_min_bulan} bulan, yaitu mulai {$tersedia->translatedFormat('j F Y')}.";
    }
}
