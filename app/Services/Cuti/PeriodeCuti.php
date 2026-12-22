<?php

namespace App\Services\Cuti;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * MODUL SEMENTARA, lihat PLAN 5.6 & 7.5. Periode kuota cuti: tahun kalender (CUTI_AWAL_PERIODE=01-01,
 * bawaan) atau tahun ajaran (07-01). Periode dinamai dengan tahun awalnya: periode 2026 tahun ajaran =
 * 1 Juli 2026 – 30 Juni 2027.
 */
final class PeriodeCuti
{
    /** @return array{0: int, 1: int} [bulan, tanggal] */
    private static function awal(): array
    {
        [$bulan, $tanggal] = array_map('intval', explode('-', (string) config('presensi.cuti.awal_periode', '01-01')));

        return [$bulan, $tanggal];
    }

    public static function tahunKalender(): bool
    {
        return self::awal() === [1, 1];
    }

    /** Periode yang memuat tanggal itu. */
    public static function dari(CarbonInterface $tanggal): int
    {
        [$bulan, $hari] = self::awal();
        $awalTahunIni = CarbonImmutable::create($tanggal->year, $bulan, $hari, 0, 0, 0, $tanggal->getTimezone());

        return $tanggal->lessThan($awalTahunIni) ? $tanggal->year - 1 : $tanggal->year;
    }

    public static function sekarang(): int
    {
        return self::dari(now());
    }

    /**
     * Tanggal pertama dan terakhir (inklusif) periode itu.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function rentang(int $periode): array
    {
        [$bulan, $hari] = self::awal();
        $mulai = CarbonImmutable::create($periode, $bulan, $hari, 0, 0, 0, now()->getTimezone());

        return [$mulai, $mulai->addYear()->subDay()];
    }

    /** "2026" (tahun kalender) atau "2026/2027" (tahun ajaran). */
    public static function label(int $periode): string
    {
        return self::tahunKalender() ? (string) $periode : $periode.'/'.($periode + 1);
    }
}
