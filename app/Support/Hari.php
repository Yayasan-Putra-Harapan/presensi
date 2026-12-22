<?php

namespace App\Support;

/**
 * Nama hari ISO-8601 (1 = Senin ... 7 = Minggu) dan label ringkas untuk daftar hari sesi,
 * mis. [1..7] → "Setiap hari", [1..6] → "Senin–Sabtu", [1, 3, 5] → "Sen, Rab, Jum".
 */
final class Hari
{
    public const NAMA = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    public const SINGKAT = [1 => 'Sen', 2 => 'Sel', 3 => 'Rab', 4 => 'Kam', 5 => 'Jum', 6 => 'Sab', 7 => 'Min'];

    /** @return list<array{value: string, label: string, singkat: string}> */
    public static function options(): array
    {
        $hasil = [];
        foreach (self::NAMA as $nomor => $nama) {
            $hasil[] = ['value' => (string) $nomor, 'label' => $nama, 'singkat' => self::SINGKAT[$nomor]];
        }

        return $hasil;
    }

    /**
     * Urutkan, buang duplikat & nilai di luar 1..7.
     *
     * @param  array<mixed>  $hari
     * @return list<int>
     */
    public static function normalisasi(array $hari): array
    {
        $bersih = [];
        foreach ($hari as $h) {
            $n = (int) $h;
            if ($n >= 1 && $n <= 7) {
                $bersih[$n] = $n;
            }
        }
        ksort($bersih);

        return array_values($bersih);
    }

    /** @param  array<mixed>  $hari */
    public static function label(array $hari): string
    {
        $hari = self::normalisasi($hari);
        $jumlah = count($hari);

        if ($jumlah === 0) {
            return '-';
        }
        if ($jumlah === 7) {
            return 'Setiap hari';
        }
        if ($jumlah === 1) {
            return self::NAMA[$hari[0]];
        }
        // Berurutan (mis. Senin–Jumat) cukup ditulis ujung-ujungnya.
        if ($jumlah >= 3 && $jumlah - 1 === $hari[$jumlah - 1] - $hari[0]) {
            return self::NAMA[$hari[0]].'–'.self::NAMA[$hari[$jumlah - 1]];
        }

        return implode(', ', array_map(fn (int $h) => self::SINGKAT[$h], $hari));
    }
}
