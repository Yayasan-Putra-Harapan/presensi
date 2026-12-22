<?php

namespace Tests\Unit;

use App\Services\MasterData\Data\BangunanMaster;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BangunanMasterTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $lokasi
     * @return array<string, mixed>
     */
    private function bangunan(array $lokasi = []): array
    {
        return array_replace([
            'id' => 7, 'kode_bangunan' => 'GDG-ASR-PA', 'nama_bangunan' => 'Asrama Putra',
            'unit_id' => 8, 'unit' => ['id' => 8, 'kode_unit' => 'BOARDING', 'nama_unit' => 'Boarding', 'jenjang' => 'BOARDING'],
        ], $lokasi);
    }

    public function test_area_geojson_dikonversi_ke_format_poligon_siboard(): void
    {
        $b = BangunanMaster::dariApi($this->bangunan([
            'latitude' => -7.4245, 'longitude' => '109.2302000',
            'area' => ['type' => 'Polygon', 'coordinates' => [[
                [109.23, -7.42], [109.24, -7.42], [109.24, -7.43], [109.23, -7.42],
            ]]],
        ]));

        $this->assertTrue($b->areaDikirim);
        $this->assertNull($b->areaGalat);
        $this->assertSame(-7.4245, $b->latitude);
        $this->assertSame(109.2302, $b->longitude);
        // [lng, lat] -> [lat, lng], titik penutup dibuang.
        $this->assertSame([[-7.42, 109.23], [-7.42, 109.24], [-7.43, 109.24]], $b->area);
    }

    public function test_area_kembali_ke_geojson_tertutup_saat_diekspor(): void
    {
        $area = ['type' => 'Polygon', 'coordinates' => [[
            [109.23, -7.42], [109.24, -7.42], [109.24, -7.43], [109.23, -7.42],
        ]]];

        $this->assertSame($area, BangunanMaster::dariApi($this->bangunan(['area' => $area]))->keApi()['area']);
    }

    public function test_respons_tanpa_kunci_area_dianggap_master_data_versi_lama(): void
    {
        $b = BangunanMaster::dariApi($this->bangunan(['koordinat' => '-7.42, 109.23']));

        $this->assertFalse($b->areaDikirim);
        $this->assertNull($b->area);
        $this->assertNull($b->latitude);
    }

    public function test_area_null_berarti_bangunan_belum_punya_area(): void
    {
        $b = BangunanMaster::dariApi($this->bangunan(['area' => null]));

        $this->assertTrue($b->areaDikirim);
        $this->assertNull($b->area);
        $this->assertNull($b->areaGalat);
    }

    /** @return iterable<string, array{0: mixed, 1: string}> */
    public static function areaRusak(): iterable
    {
        yield 'bukan polygon' => [['type' => 'Point', 'coordinates' => [109.23, -7.42]], 'bukan GeoJSON Polygon'];
        yield 'teks' => ['-7.42, 109.23', 'bukan GeoJSON Polygon'];
        yield 'titik bukan angka' => [['type' => 'Polygon', 'coordinates' => [[['a', 'b'], [1, 1], [1, 0], ['a', 'b']]]], 'titik ke-1'];
        yield 'lat di luar rentang (urutan tertukar)' => [['type' => 'Polygon', 'coordinates' => [[[-7.42, 109.23], [-7.42, 109.24], [-7.43, 109.24], [-7.42, 109.23]]]], 'di luar rentang'];
        yield 'dua titik' => [['type' => 'Polygon', 'coordinates' => [[[0, 0], [1, 1], [0, 0]]]], 'kurang dari 3 titik'];
        yield 'berpotongan' => [['type' => 'Polygon', 'coordinates' => [[[0, 0], [1, 1], [0, 1], [1, 0], [0, 0]]]], 'saling memotong'];
    }

    #[DataProvider('areaRusak')]
    public function test_area_rusak_ditandai_galat_tanpa_menggagalkan_pembacaan(mixed $area, string $pesan): void
    {
        $b = BangunanMaster::dariApi($this->bangunan(['area' => $area]));

        $this->assertNull($b->area);
        $this->assertStringContainsString($pesan, (string) $b->areaGalat);
    }
}
