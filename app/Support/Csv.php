<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Unduhan CSV yang rapi dibuka di Excel berbahasa Indonesia: UTF-8 dengan BOM dan pemisah titik koma
 * (pemisah daftar bawaan Excel locale Indonesia, karena koma dipakai sebagai desimal).
 *
 * Nomor panjang (NIP 18 digit, NUPTK) ditulis ="…" supaya Excel tidak mengubahnya menjadi notasi ilmiah
 * dan membulatkan digit terakhir. Teks yang diawali = + - @ diberi tanda kutip satu supaya tidak
 * dijalankan sebagai rumus (CSV injection).
 */
final class Csv
{
    /**
     * @param  list<list<string|int|float|null>>  $baris
     */
    public static function unduh(string $namaBerkas, array $baris): StreamedResponse
    {
        return response()->streamDownload(function () use ($baris) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            foreach ($baris as $b) {
                fputcsv($out, array_map(self::sel(...), $b), ';', '"', '');
            }
            fclose($out);
        }, $namaBerkas, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function sel(string|int|float|null $nilai): string
    {
        if ($nilai === null) {
            return '';
        }
        $teks = (string) $nilai;

        if (is_string($nilai) && preg_match('/^\d{12,}$/', $teks) === 1) {
            return '="'.$teks.'"';
        }
        if (is_string($nilai) && $teks !== '' && in_array($teks[0], ['=', '+', '-', '@'], true)) {
            return "'".$teks;
        }

        return $teks;
    }
}
