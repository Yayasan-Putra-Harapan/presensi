<?php

namespace App\Services\Cuti;

use App\Enums\JenisSesi;
use App\Enums\SatuanCuti;
use App\Models\JenisCuti;
use App\Models\User;
use App\Services\Presensi\JadwalSesi;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * MODUL SEMENTARA, lihat PLAN 5.6 & 7.5. Berapa hari sebuah cuti, dirinci per periode cuti.
 *
 *  - hari kerja   : tanggal di rentang cuti yang pegawai itu wajib presensi `datang` (JadwalSesi), jadi
 *                   akhir pekan dan hari libur unitnya tidak terpotong.
 *  - hari kalender: semua tanggal.
 *
 * Cuti yang melewati batas periode dihitung ke periode masing-masing harinya.
 */
final class HitungHariCuti
{
    public function __construct(private readonly JadwalSesi $jadwal) {}

    /**
     * @param  CarbonInterface  $sampai  tanggal terakhir cuti (inklusif)
     * @return array<int, int> [2026 => 3, ...] (periode => hari), hanya periode yang berisi hari cuti
     */
    public function rincian(User $pegawai, JenisCuti $jenis, CarbonInterface $mulai, CarbonInterface $sampai): array
    {
        $awal = CarbonImmutable::instance($mulai)->startOfDay();
        $akhir = CarbonImmutable::instance($sampai)->startOfDay();
        if ($akhir->lessThan($awal)) {
            return [];
        }

        if ($jenis->satuan === SatuanCuti::HariKalender) {
            $tanggal = [];
            for ($d = $awal; $d->lessThanOrEqualTo($akhir); $d = $d->addDay()) {
                $tanggal[] = $d;
            }
        } else {
            $tanggal = [];
            foreach ($this->jadwal->untukRentang($pegawai, $awal, $akhir) as $hari => $jadwal) {
                if ($jadwal->sesiJenis(JenisSesi::Datang) !== null) {
                    $tanggal[] = CarbonImmutable::parse($hari, $awal->getTimezone());
                }
            }
        }

        $rincian = [];
        foreach ($tanggal as $d) {
            $p = PeriodeCuti::dari($d);
            $rincian[$p] = ($rincian[$p] ?? 0) + 1;
        }
        ksort($rincian);

        return $rincian;
    }

    /** @param  array<int, int>|null  $rincian */
    public static function total(?array $rincian): int
    {
        return array_sum($rincian ?? []);
    }
}
