<?php

namespace App\Support;

/**
 * Validasi bentuk poligon area gedung. Format titik: [lat, lng] (urutan Leaflet), tanpa titik penutup.
 * Pengecekan titik-di-dalam-poligon (ray casting) untuk presensi ada di modul presensi.
 */
final class Poligon
{
    /**
     * Normalisasi: buang titik penutup yang sama dengan titik pertama, ubah ke float.
     *
     * @param  array<int, array<int, float|int|string>>  $titik
     * @return list<array{0: float, 1: float}>
     */
    public static function normalisasi(array $titik): array
    {
        $hasil = array_values(array_map(
            fn (array $t) => [(float) $t[0], (float) $t[1]],
            $titik,
        ));

        $n = count($hasil);
        if ($n > 1 && $hasil[0] === $hasil[$n - 1]) {
            array_pop($hasil);
        }

        return $hasil;
    }

    /**
     * True bila ada dua sisi tidak bersebelahan yang saling memotong (poligon "terpelintir").
     * O(n²) cukup untuk poligon lahan yang hanya puluhan titik.
     *
     * @param  list<array{0: float, 1: float}>  $titik
     */
    public static function berpotonganSendiri(array $titik): bool
    {
        $n = count($titik);
        if ($n < 4) {
            return false;
        }

        for ($i = 0; $i < $n; $i++) {
            $a1 = $titik[$i];
            $a2 = $titik[($i + 1) % $n];

            for ($j = $i + 1; $j < $n; $j++) {
                // Sisi bersebelahan berbagi satu titik, wajar bersentuhan.
                if ($j === $i || ($j + 1) % $n === $i || ($i + 1) % $n === $j) {
                    continue;
                }

                if (self::segmenBerpotongan($a1, $a2, $titik[$j], $titik[($j + 1) % $n])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array{0: float, 1: float}  $p1
     * @param  array{0: float, 1: float}  $p2
     * @param  array{0: float, 1: float}  $q1
     * @param  array{0: float, 1: float}  $q2
     */
    private static function segmenBerpotongan(array $p1, array $p2, array $q1, array $q2): bool
    {
        $d1 = self::arah($q1, $q2, $p1);
        $d2 = self::arah($q1, $q2, $p2);
        $d3 = self::arah($p1, $p2, $q1);
        $d4 = self::arah($p1, $p2, $q2);

        if ((($d1 > 0 && $d2 < 0) || ($d1 < 0 && $d2 > 0)) && (($d3 > 0 && $d4 < 0) || ($d3 < 0 && $d4 > 0))) {
            return true;
        }

        return ($d1 == 0.0 && self::diSegmen($q1, $q2, $p1))
            || ($d2 == 0.0 && self::diSegmen($q1, $q2, $p2))
            || ($d3 == 0.0 && self::diSegmen($p1, $p2, $q1))
            || ($d4 == 0.0 && self::diSegmen($p1, $p2, $q2));
    }

    /**
     * Hasil kali silang (b - a) × (c - a).
     *
     * @param  array{0: float, 1: float}  $a
     * @param  array{0: float, 1: float}  $b
     * @param  array{0: float, 1: float}  $c
     */
    private static function arah(array $a, array $b, array $c): float
    {
        return ($b[0] - $a[0]) * ($c[1] - $a[1]) - ($b[1] - $a[1]) * ($c[0] - $a[0]);
    }

    /**
     * @param  array{0: float, 1: float}  $a
     * @param  array{0: float, 1: float}  $b
     * @param  array{0: float, 1: float}  $c
     */
    private static function diSegmen(array $a, array $b, array $c): bool
    {
        return min($a[0], $b[0]) <= $c[0] && $c[0] <= max($a[0], $b[0])
            && min($a[1], $b[1]) <= $c[1] && $c[1] <= max($a[1], $b[1]);
    }
}
