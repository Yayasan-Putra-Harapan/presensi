<?php

namespace App\Services\Presensi;

/**
 * Geofencing presensi (PLAN 4.4). Titik & poligon memakai urutan Leaflet [lat, lng], sama dengan
 * kolom gedung.poligon. Bidang datar lat/lng cukup untuk lahan ratusan meter yang tidak melintasi
 * garis 180°. Sengaja tidak memakai tipe spasial MySQL: proposal meminta ray casting di backend.
 */
final class Geo
{
    private const JARI_JARI_BUMI = 6_371_000.0;

    /**
     * Ray casting (aturan genap-ganjil): tarik sinar mendatar dari titik, hitung berapa sisi yang
     * dipotong. Ganjil = di dalam. Berlaku juga untuk poligon cekung (mis. bentuk L).
     *
     * @param  array<int, array{0: float, 1: float}>  $poligon  [[lat, lng], ...], minimal 3 titik
     */
    public static function titikDalamPoligon(float $lat, float $lng, array $poligon): bool
    {
        $poligon = array_values($poligon);
        $n = count($poligon);
        if ($n < 3) {
            return false;
        }

        $dalam = false;
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            [$yi, $xi] = $poligon[$i]; // y = latitude, x = longitude
            [$yj, $xj] = $poligon[$j];

            // Bagian kedua hanya dievaluasi bila yi ≠ yj, jadi pembagian aman.
            $memotong = (($yi > $lat) !== ($yj > $lat))
                && ($lng < ($xj - $xi) * ($lat - $yi) / ($yj - $yi) + $xi);

            if ($memotong) {
                $dalam = ! $dalam;
            }
        }

        return $dalam;
    }

    /** Jarak dua titik di permukaan bumi (haversine), meter. */
    public static function jarakMeter(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $h = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * self::JARI_JARI_BUMI * asin(min(1.0, sqrt($h)));
    }

    /**
     * Jarak terdekat titik ke tepi poligon (meter); 0 bila titik di dalam. Dipakai untuk pesan
     * "Anda ±40 m di luar area". Proyeksi equirectangular lokal di sekitar titik, cukup untuk
     * jarak ratusan meter.
     *
     * @param  array<int, array{0: float, 1: float}>  $poligon
     */
    public static function jarakKePoligon(float $lat, float $lng, array $poligon): float
    {
        $poligon = array_values($poligon);
        $n = count($poligon);
        if ($n === 0) {
            return INF;
        }
        if (self::titikDalamPoligon($lat, $lng, $poligon)) {
            return 0.0;
        }

        $mPerDerajatLat = M_PI * self::JARI_JARI_BUMI / 180;
        $mPerDerajatLng = $mPerDerajatLat * cos(deg2rad($lat));
        // Koordinat lokal (meter) dengan titik presensi sebagai pusat (0, 0).
        $lokal = fn (array $t) => [($t[1] - $lng) * $mPerDerajatLng, ($t[0] - $lat) * $mPerDerajatLat];

        $terdekat = INF;
        for ($i = 0, $j = $n - 1; $i < $n; $j = $i++) {
            [$ax, $ay] = $lokal($poligon[$j]);
            [$bx, $by] = $lokal($poligon[$i]);
            $terdekat = min($terdekat, self::jarakAsalKeSegmen($ax, $ay, $bx, $by));
        }

        return $terdekat;
    }

    private static function jarakAsalKeSegmen(float $ax, float $ay, float $bx, float $by): float
    {
        $dx = $bx - $ax;
        $dy = $by - $ay;
        $panjang2 = $dx * $dx + $dy * $dy;

        // Proyeksi titik asal ke garis AB, dijepit ke ujung segmen.
        $t = $panjang2 > 0.0 ? max(0.0, min(1.0, -($ax * $dx + $ay * $dy) / $panjang2)) : 0.0;

        return hypot($ax + $t * $dx, $ay + $t * $dy);
    }
}
