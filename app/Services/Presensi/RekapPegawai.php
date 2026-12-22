<?php

namespace App\Services\Presensi;

use App\Enums\JenisSesi;
use App\Exceptions\AksiDitolak;
use App\Models\HariLibur;
use App\Models\Unit;
use App\Models\User;
use App\Services\Akses\CakupanPetugas;
use App\Services\Cuti\PeriodeCuti;
use App\Services\Cuti\SumberKuotaCuti;
use App\Services\Kepegawaian\RiwayatUnit;
use Carbon\CarbonImmutable;

/**
 * Rekap kehadiran pegawai (PLAN 4.5, 7.3): per hari jam & status datang/pulang, menit terlambat, sumber
 * (gps/manual/izin), dan ringkasan rentang. Memakai StatusKehadiran apa adanya, tidak menghitung ulang
 * aturan, sehingga angka rekap = riwayat pegawai = API integrasi.
 *
 * Filter unit memakai unit per tanggal (riwayat unit): pegawai yang mutasi di tengah rentang hanya
 * dihitung pada tanggal ia berada di unit itu.
 */
final class RekapPegawai
{
    public function __construct(
        private readonly StatusKehadiran $status,
        private readonly RiwayatUnit $riwayat,
        private readonly CakupanPetugas $cakupan,
        private readonly SumberKuotaCuti $kuota,
    ) {}

    /**
     * Rentang dari query string; bawaan bulan ini sampai hari ini.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     *
     * @throws AksiDitolak
     */
    public static function rentang(?string $dari, ?string $sampai): array
    {
        $tz = now()->getTimezone();
        $hariIni = CarbonImmutable::instance(now())->startOfDay();
        $baca = fn (?string $v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $v, $tz) : null;

        $awal = $baca($dari) ?: $hariIni->startOfMonth();
        $akhir = $baca($sampai) ?: ($awal->endOfMonth()->startOfDay()->lessThan($hariIni) ? $awal->endOfMonth()->startOfDay() : $hariIni);

        if ($akhir->lessThan($awal)) {
            throw new AksiDitolak('Tanggal akhir tidak boleh sebelum tanggal awal.', 422);
        }
        $maks = (int) config('presensi.rekap_maks_hari', 31);
        if ($awal->diffInDays($akhir) + 1 > $maks) {
            throw new AksiDitolak("Rentang rekap paling panjang {$maks} hari.", 422);
        }

        return [$awal, $akhir];
    }

    /**
     * Rekap untuk halaman web. `unitId` di luar cakupan petugas diabaikan.
     *
     * @return array<string, mixed>
     */
    public function data(User $petugas, CarbonImmutable $dari, CarbonImmutable $sampai, ?int $unitId = null, ?string $cari = null): array
    {
        $terlihat = $this->cakupan->unitTerlihat($petugas);
        $unit = $unitId !== null && ($terlihat === null || in_array($unitId, $terlihat, true)) ? [$unitId] : $terlihat;
        $hasil = $this->hitung($unit, $dari, $sampai, $cari);
        $kode = Unit::query()->pluck('kode', 'id');

        $tanggal = [];
        $libur = HariLibur::query()->with('unit:id')
            ->whereDate('mulai', '<=', $sampai->format('Y-m-d'))
            ->whereDate('selesai', '>=', $dari->format('Y-m-d'))
            ->get();
        for ($d = $dari; $d->lessThanOrEqualTo($sampai); $d = $d->addDay()) {
            $hari = $d->format('Y-m-d');
            $tanggal[] = [
                'tanggal' => $hari,
                'tgl' => $d->format('j'),
                'hari' => $d->translatedFormat('D'),
                'akhir_pekan' => $d->isWeekend(),
                // Libur semua unit, atau libur unit yang sedang disaring.
                'libur' => $libur->first(fn (HariLibur $l) => $l->berlaku($hari, null) || ($unit !== null && count($unit) === 1 && $l->berlaku($hari, $unit[0])))?->keterangan,
            ];
        }

        $baris = [];
        foreach ($hasil as $r) {
            $harian = [];
            foreach ($r['harian'] as $t => $h) {
                $harian[$t] = [
                    'datang' => $h['datang'] === null ? null : self::selRingkas($h['datang']),
                    'pulang' => $h['pulang'] === null ? null : self::selRingkas($h['pulang']),
                ];
            }
            $baris[] = [
                'user' => $r['user'],
                'unit' => $kode[$r['unit_id']] ?? null,
                'ringkasan' => $r['ringkasan'],
                'harian' => $harian,
            ];
        }

        return [
            'dari' => $dari->format('Y-m-d'),
            'sampai' => $sampai->format('Y-m-d'),
            'label' => $dari->isSameDay($sampai) ? $dari->translatedFormat('j F Y') : $dari->translatedFormat('j M').' – '.$sampai->translatedFormat('j M Y'),
            'unit_id' => $unit === [$unitId] ? $unitId : null,
            'opsi_unit' => Unit::query()->aktif()->when($terlihat !== null, fn ($q) => $q->whereKey($terlihat))->urut()->get()
                ->map(fn (Unit $u) => ['value' => (string) $u->id, 'label' => $u->kode])->values()->all(),
            'tanggal' => $tanggal,
            'baris' => $baris,
            'total' => self::jumlahkan(array_column($hasil, 'ringkasan')),
        ];
    }

    /**
     * Baris CSV: `ringkasan` (satu baris per pegawai) atau `harian` (satu baris per pegawai per tanggal).
     *
     * @return list<list<string|int|float|null>>
     */
    public function csv(User $petugas, CarbonImmutable $dari, CarbonImmutable $sampai, ?int $unitId = null, string $jenis = 'ringkasan'): array
    {
        $terlihat = $this->cakupan->unitTerlihat($petugas);
        $unit = $unitId !== null && ($terlihat === null || in_array($unitId, $terlihat, true)) ? [$unitId] : $terlihat;
        $hasil = $this->hitung($unit, $dari, $sampai, null);
        $kode = Unit::query()->pluck('kode', 'id');

        if ($jenis === 'harian') {
            $baris = [['Tanggal', 'Nomor induk', 'Nama', 'Unit', 'Datang', 'Status datang', 'Menit terlambat', 'Pulang', 'Status pulang', 'Sumber', 'Keterangan']];
            foreach ($hasil as $r) {
                foreach ($r['harian'] as $t => $h) {
                    $d = $h['datang'];
                    $p = $h['pulang'];
                    $ket = array_filter([
                        $d['izin'] ?? null,
                        ($d['berizin'] ?? false) ? 'terlambat berizin' : null,
                        ($d['manual'] ?? false) || ($p['manual'] ?? false) ? 'koreksi manual' : null,
                    ]);
                    $baris[] = [
                        $t, (string) $r['user']['nomor_induk'], $r['user']['name'], $kode[$h['unit_id']] ?? '',
                        $d['jam'] ?? '', $d['status_label'] ?? '', $d['menit_terlambat'] ?? 0,
                        $p['jam'] ?? '', $p['status_label'] ?? '',
                        implode('/', array_unique(array_filter([$d['sumber'] ?? null, $p['sumber'] ?? null], fn ($s) => $s !== null && $s !== '-'))),
                        implode('; ', $ket),
                    ];
                }
            }

            return $baris;
        }

        $baris = [['Nomor induk', 'Nama', 'Unit', 'Kategori', 'Status kepegawaian', 'Hari wajib', 'Hadir', 'Tepat waktu', 'Terlambat', 'Menit terlambat', 'Dinas luar', 'Izin', 'Sakit', 'Cuti', 'Alpa', 'Pulang tidak tercatat', 'Koreksi manual', 'Persen hadir']];
        foreach ($hasil as $r) {
            $s = $r['ringkasan'];
            $baris[] = [
                (string) $r['user']['nomor_induk'], $r['user']['name'], $kode[$r['unit_id']] ?? '', $r['user']['kategori'], (string) $r['user']['status_kepegawaian'],
                $s['hari_wajib'], $s['hadir'], $s['tepat_waktu'], $s['terlambat'], $s['menit_terlambat'], $s['dinas_luar'],
                $s['izin'], $s['sakit'], $s['cuti'], $s['alpa'], $s['pulang_tidak_tercatat'], $s['koreksi_manual'],
                $s['persen'] === null ? '' : str_replace('.', ',', (string) $s['persen']),
            ];
        }

        return $baris;
    }

    /**
     * Bentuk API integrasi (PLAN 7.3) untuk Keuangan & BI, dikunci dengan master_karyawan_id.
     *
     * @return list<array<string, mixed>>
     */
    public function integrasi(CarbonImmutable $dari, CarbonImmutable $sampai, ?string $kodeUnit = null): array
    {
        $unit = null;
        if ($kodeUnit !== null && $kodeUnit !== '') {
            $u = Unit::query()->where('kode', $kodeUnit)->first();
            if ($u === null) {
                throw new AksiDitolak("Unit {$kodeUnit} tidak dikenal.", 422);
            }
            $unit = [$u->id];
        }

        $hasil = $this->hitung($unit, $dari, $sampai, null);
        $kode = Unit::query()->pluck('kode', 'id');
        $periode = PeriodeCuti::dari($sampai);
        $pegawai = User::query()->whereKey(array_column(array_column($hasil, 'user'), 'id'))->get()->keyBy('id');
        $kuota = $this->kuota->ringkasanBanyak($pegawai, $periode);

        $data = [];
        foreach ($hasil as $r) {
            $u = $pegawai->get($r['user']['id']);
            if (! $u instanceof User) {
                continue;
            }
            $s = $r['ringkasan'];
            $cuti = $kuota[$u->id] ?? [];
            $tahunan = collect($cuti)->firstWhere('kode', 'tahunan') ?? ($cuti[0] ?? null);

            $harian = [];
            foreach ($r['harian'] as $t => $h) {
                $harian[] = [
                    'tanggal' => $t,
                    'unit' => $kode[$h['unit_id']] ?? null,
                    'datang' => $h['datang']['jam'] ?? null,
                    'status_datang' => $h['datang']['status'] ?? null,
                    'menit_terlambat' => $h['datang']['menit_terlambat'] ?? 0,
                    'pulang' => $h['pulang']['jam'] ?? null,
                    'status_pulang' => $h['pulang']['status'] ?? null,
                    'sumber' => $h['datang']['sumber'] ?? $h['pulang']['sumber'] ?? '-',
                    'manual' => ($h['datang']['manual'] ?? false) || ($h['pulang']['manual'] ?? false),
                ];
            }

            $data[] = [
                'master_karyawan_id' => $u->master_karyawan_id,
                'nomor_induk' => $u->nomor_induk,
                'nama' => $u->name,
                'unit' => $kode[$r['unit_id']] ?? null,
                'kategori' => $r['user']['kategori'],
                'status_kepegawaian' => $u->status_kepegawaian,
                'ringkasan' => [
                    'hari_wajib' => $s['hari_wajib'],
                    'hadir' => $s['hadir'],
                    'tepat_waktu' => $s['tepat_waktu'],
                    'terlambat' => $s['terlambat'],
                    'menit_terlambat' => $s['menit_terlambat'],
                    'dinas_luar' => $s['dinas_luar'],
                    'izin' => $s['izin'],
                    'sakit' => $s['sakit'],
                    'cuti' => $s['cuti'],
                    'alpa' => $s['alpa'],
                    'belum' => $s['belum'],
                    'pulang_tidak_tercatat' => $s['pulang_tidak_tercatat'],
                    'koreksi_manual' => $s['koreksi_manual'],
                    'persen' => $s['persen'],
                ],
                'cuti_tahunan' => $tahunan === null ? null : [
                    'periode' => $tahunan['periode'],
                    'jatah' => $tahunan['jatah'],
                    'terpakai' => $tahunan['terpakai'],
                    'menunggu' => $tahunan['menunggu'],
                    'sisa' => $tahunan['sisa'],
                ],
                'harian' => $harian,
            ];
        }

        return $data;
    }

    /**
     * Hitungan inti: pegawai di unit itu (per tanggal) beserta status hariannya.
     *
     * @param  list<int>|null  $unit  null = semua unit
     * @return list<array{user: array{id: int, name: string, nomor_induk: string|null, kategori: string|null, status_kepegawaian: string|null}, unit_id: int|null, ringkasan: array<string, mixed>, harian: array<string, array{unit_id: int, datang: array<string, mixed>|null, pulang: array<string, mixed>|null}>}>
     */
    private function hitung(?array $unit, CarbonImmutable $dari, CarbonImmutable $sampai, ?string $cari): array
    {
        $query = User::query()->pegawai()->orderBy('name');
        $query->whereKey($unit === null
            ? $this->riwayat->penggunaDiUnit(array_values(Unit::query()->pluck('id')->map(fn ($v) => (int) $v)->all()), $dari, $sampai)
            : $this->riwayat->penggunaDiUnit($unit, $dari, $sampai));
        if (is_string($cari) && trim($cari) !== '') {
            $query->cari($cari);
        }
        $pegawai = $query->get();

        $catatan = $this->status->rentangBanyak($pegawai, $dari, $sampai);
        $hasil = [];

        foreach ($pegawai as $u) {
            $daftar = array_values(array_filter($catatan[$u->id] ?? [], fn (CatatanKehadiran $c) => $unit === null || in_array($c->unitId, $unit, true)));
            if ($daftar === []) {
                continue; // tidak wajib di rentang/unit ini (mis. wajib_presensi dimatikan)
            }

            $harian = [];
            foreach ($daftar as $c) {
                $harian[$c->tanggal] ??= ['unit_id' => $c->unitId, 'datang' => null, 'pulang' => null];
                $harian[$c->tanggal][$c->sesi->jenis === JenisSesi::Datang ? 'datang' : 'pulang'] = LayananPresensi::sel($c);
            }

            $terakhir = end($daftar);
            $hasil[] = [
                'user' => [
                    'id' => $u->id,
                    'name' => $u->name,
                    'nomor_induk' => $u->nomor_induk,
                    'kategori' => $terakhir->kategori->value,
                    'status_kepegawaian' => $u->status_kepegawaian,
                ],
                'unit_id' => $terakhir->unitId,
                'ringkasan' => StatusKehadiran::ringkas($daftar),
                'harian' => $harian,
            ];
        }

        return $hasil;
    }

    /**
     * Sel ringkas untuk matriks web (supaya props tidak membengkak).
     *
     * @param  array<string, mixed>  $sel
     * @return array<string, mixed>
     */
    private static function selRingkas(array $sel): array
    {
        return [
            'sesi_id' => $sel['sesi_id'],
            'status' => $sel['status'],
            'jam' => $sel['jam'],
            'menit' => $sel['menit_terlambat'],
            'manual' => $sel['manual'],
            'berizin' => $sel['berizin'],
            'izin' => $sel['izin'],
            'menunggu' => $sel['menunggu_izin'] || $sel['menunggu_koreksi'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $ringkasan
     * @return array<string, int|float|null>
     */
    private static function jumlahkan(array $ringkasan): array
    {
        $kunci = ['hari_wajib', 'hadir', 'tepat_waktu', 'terlambat', 'menit_terlambat', 'dinas_luar', 'izin', 'sakit', 'cuti', 'alpa', 'belum', 'pulang_tidak_tercatat', 'koreksi_manual'];
        $total = array_fill_keys($kunci, 0);
        foreach ($ringkasan as $r) {
            foreach ($kunci as $k) {
                $total[$k] += (int) $r[$k];
            }
        }
        $penyebut = $total['hari_wajib'] - $total['izin'] - $total['sakit'] - $total['cuti'];
        $total['persen'] = $penyebut > 0 ? round($total['hadir'] / $penyebut * 100, 1) : null;

        return $total;
    }
}
