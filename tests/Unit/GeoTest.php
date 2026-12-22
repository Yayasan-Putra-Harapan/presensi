<?php

namespace Tests\Unit;

use App\Services\Presensi\Geo;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Ray casting & haversine (PLAN 4.4). Titik & poligon: [lat, lng].
 */
class GeoTest extends TestCase
{
    private const LAT = -7.4245;

    private const LNG = 109.2302;

    /** Persegi ±0,0002° (≈ 44 × 44 m) di sekitar titik tengah, sama dengan GedungFactory::denganArea(). */
    private static function persegi(): array
    {
        $d = 0.0002;

        return [
            [self::LAT - $d, self::LNG - $d],
            [self::LAT - $d, self::LNG + $d],
            [self::LAT + $d, self::LNG + $d],
            [self::LAT + $d, self::LNG - $d],
        ];
    }

    /**
     * 20 titik uji (meniru pengujian 20 titik Hakim dkk.): 10 di dalam, 10 di luar.
     *
     * @return array<string, array{float, float, bool}>
     */
    public static function titikPersegi(): array
    {
        $kasus = [];
        $dalam = [[0, 0], [0.0001, 0.0001], [-0.0001, -0.0001], [0.00015, -0.00015], [-0.00015, 0.00015],
            [0.00019, 0], [-0.00019, 0], [0, 0.00019], [0, -0.00019], [0.0001, -0.00005]];
        $luar = [[0.0003, 0], [-0.0003, 0], [0, 0.0003], [0, -0.0003], [0.00021, 0.00021],
            [-0.00021, -0.00021], [0.001, 0.001], [0.0002001, 0], [0, -0.0002001], [-0.01, 0.01]];

        foreach ($dalam as $i => [$dLat, $dLng]) {
            $kasus['dalam '.($i + 1)] = [self::LAT + $dLat, self::LNG + $dLng, true];
        }
        foreach ($luar as $i => [$dLat, $dLng]) {
            $kasus['luar '.($i + 1)] = [self::LAT + $dLat, self::LNG + $dLng, false];
        }

        return $kasus;
    }

    #[DataProvider('titikPersegi')]
    public function test_titik_di_dalam_dan_luar_persegi(float $lat, float $lng, bool $harapan): void
    {
        $this->assertSame($harapan, Geo::titikDalamPoligon($lat, $lng, self::persegi()));
    }

    public function test_poligon_cekung_bentuk_l(): void
    {
        // L: lat 0..1 untuk lng 0..2, ditambah lat 1..2 untuk lng 0..1.
        $l = [[0, 0], [0, 2], [1, 2], [1, 1], [2, 1], [2, 0]];

        $this->assertTrue(Geo::titikDalamPoligon(0.5, 1.5, $l), 'kaki mendatar');
        $this->assertTrue(Geo::titikDalamPoligon(1.5, 0.5, $l), 'kaki tegak');
        $this->assertFalse(Geo::titikDalamPoligon(1.5, 1.5, $l), 'lekukan L di luar');
        $this->assertFalse(Geo::titikDalamPoligon(2.5, 0.5, $l));
    }

    public function test_poligon_tidak_lengkap_selalu_di_luar(): void
    {
        $this->assertFalse(Geo::titikDalamPoligon(0, 0, []));
        $this->assertFalse(Geo::titikDalamPoligon(0, 0, [[0, 0], [1, 1]]));
    }

    public function test_haversine(): void
    {
        // 1° lintang = π·R/180 ≈ 111.195 m.
        $this->assertEqualsWithDelta(111_194.9, Geo::jarakMeter(0, 0, 1, 0), 1);
        $this->assertEqualsWithDelta(0.0, Geo::jarakMeter(self::LAT, self::LNG, self::LAT, self::LNG), 1e-9);
        // 0,0002° lintang ≈ 22 m.
        $this->assertEqualsWithDelta(22.24, Geo::jarakMeter(self::LAT, self::LNG, self::LAT + 0.0002, self::LNG), 0.05);
    }

    public function test_jarak_ke_tepi_poligon(): void
    {
        $this->assertSame(0.0, Geo::jarakKePoligon(self::LAT, self::LNG, self::persegi()));
        // 0,0005° di utara titik tengah = 0,0003° di luar tepi atas ≈ 33,4 m.
        $this->assertEqualsWithDelta(33.36, Geo::jarakKePoligon(self::LAT + 0.0005, self::LNG, self::persegi()), 0.3);
        $this->assertSame(INF, Geo::jarakKePoligon(0, 0, []));
    }
}
