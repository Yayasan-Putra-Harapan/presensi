<?php

namespace App\Services\MasterData\Data;

use App\Services\MasterData\MasterDataTidakTersedia;

/**
 * Pembaca nilai bertipe dari JSON Master Data. Field yang hilang atau bertipe lain dibaca sebagai
 * null, kecuali field wajib yang langsung menggagalkan sinkronisasi (kontrak API berubah).
 */
final class Baca
{
    /** @param array<mixed> $data */
    public static function teks(array $data, string $kunci): ?string
    {
        $nilai = $data[$kunci] ?? null;

        if (is_int($nilai) || is_float($nilai)) {
            return (string) $nilai;
        }

        if (! is_string($nilai)) {
            return null;
        }

        $nilai = trim($nilai);

        return $nilai === '' ? null : $nilai;
    }

    /** @param array<mixed> $data */
    public static function teksWajib(array $data, string $kunci, string $konteks): string
    {
        return self::teks($data, $kunci)
            ?? throw MasterDataTidakTersedia::formatTidakSesuai("{$konteks} tanpa field '{$kunci}'");
    }

    /** @param array<mixed> $data */
    public static function angka(array $data, string $kunci): ?int
    {
        $nilai = $data[$kunci] ?? null;

        return match (true) {
            is_int($nilai) => $nilai,
            is_string($nilai) && ctype_digit($nilai) => (int) $nilai,
            default => null,
        };
    }

    /**
     * Angka pecahan (mis. latitude). Teks angka diterima karena kolom decimal bisa dikirim sebagai string.
     *
     * @param  array<mixed>  $data
     */
    public static function desimal(array $data, string $kunci): ?float
    {
        $nilai = $data[$kunci] ?? null;

        return is_int($nilai) || is_float($nilai) || (is_string($nilai) && is_numeric($nilai))
            ? (float) $nilai
            : null;
    }

    /** @param array<mixed> $data */
    public static function angkaWajib(array $data, string $kunci, string $konteks): int
    {
        return self::angka($data, $kunci)
            ?? throw MasterDataTidakTersedia::formatTidakSesuai("{$konteks} tanpa field '{$kunci}'");
    }

    /** @param array<mixed> $data */
    public static function bool(array $data, string $kunci, bool $bawaan = false): bool
    {
        $nilai = $data[$kunci] ?? null;

        return match (true) {
            is_bool($nilai) => $nilai,
            is_int($nilai) => $nilai === 1,
            is_string($nilai) => in_array(strtolower($nilai), ['1', 'true'], true),
            default => $bawaan,
        };
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>|null
     */
    public static function objek(array $data, string $kunci): ?array
    {
        $nilai = $data[$kunci] ?? null;

        return is_array($nilai) ? $nilai : null;
    }

    /** L / P; nilai lain dianggap tidak diketahui. */
    public static function jenisKelamin(?string $nilai): ?string
    {
        $nilai = $nilai === null ? null : strtoupper($nilai);

        return in_array($nilai, ['L', 'P'], true) ? $nilai : null;
    }
}
