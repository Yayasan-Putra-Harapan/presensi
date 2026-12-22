<?php

namespace App\Services\MasterData\Data;

use App\Support\Poligon;

/**
 * Satu bangunan dari GET /bangunan Master Data (BangunanResource dengan relasi unit).
 *
 * Lokasi (sejak 2026-12-04, menggantikan `koordinat`):
 *  - `latitude`, `longitude`: titik penanda bangunan.
 *  - `area`: batas bangunan, GeoJSON Polygon (RFC 7946) dengan posisi [longitude, latitude] dan ring
 *    tertutup. Di sini langsung dikonversi ke format `gedung.poligon`: [[lat, lng], ...] tanpa
 *    titik penutup.
 *
 * `areaDikirim` = false bila respons tidak memuat kunci `area` sama sekali (Master Data versi lama);
 * sinkronisasi lalu tidak menyentuh poligon. `areaGalat` terisi bila area dikirim tetapi tidak bisa
 * dipakai untuk geofencing; area itu diabaikan dan dicatat sebagai konflik.
 */
final readonly class BangunanMaster
{
    /**
     * @param  list<array{0: float, 1: float}>|null  $area  [[lat, lng], ...] tanpa titik penutup
     */
    public function __construct(
        public int $id,
        public string $kode,
        public string $nama,
        public ?int $unitId,
        public ?string $unitKode,
        public ?string $unitNama,
        public ?string $unitJenjang,
        public ?int $jumlahLantai,
        public ?string $kondisi,
        public ?string $keterangan,
        public ?float $latitude = null,
        public ?float $longitude = null,
        public ?array $area = null,
        public bool $areaDikirim = false,
        public ?string $areaGalat = null,
    ) {}

    /** @param array<mixed> $data */
    public static function dariApi(array $data): self
    {
        $unit = Baca::objek($data, 'unit');
        $areaDikirim = array_key_exists('area', $data);
        [$area, $galat] = $areaDikirim ? self::bacaArea($data['area']) : [null, null];

        return new self(
            id: Baca::angkaWajib($data, 'id', 'bangunan'),
            kode: Baca::teksWajib($data, 'kode_bangunan', 'bangunan'),
            nama: Baca::teksWajib($data, 'nama_bangunan', 'bangunan'),
            unitId: Baca::angka($data, 'unit_id') ?? ($unit === null ? null : Baca::angka($unit, 'id')),
            unitKode: $unit === null ? null : Baca::teks($unit, 'kode_unit'),
            unitNama: $unit === null ? null : Baca::teks($unit, 'nama_unit'),
            unitJenjang: $unit === null ? null : Baca::teks($unit, 'jenjang'),
            jumlahLantai: Baca::angka($data, 'jumlah_lantai'),
            kondisi: Baca::teks($data, 'kondisi'),
            keterangan: Baca::teks($data, 'keterangan'),
            latitude: Baca::desimal($data, 'latitude'),
            longitude: Baca::desimal($data, 'longitude'),
            area: $area,
            areaDikirim: $areaDikirim,
            areaGalat: $galat,
        );
    }

    /**
     * GeoJSON Polygon -> [[lat, lng], ...]. Hanya ring luar yang dipakai; Master Data sendiri menolak
     * poligon berlubang.
     *
     * @return array{0: list<array{0: float, 1: float}>|null, 1: string|null} [area, pesan galat]
     */
    public static function bacaArea(mixed $nilai): array
    {
        if ($nilai === null) {
            return [null, null];
        }

        $ring = is_array($nilai) && ($nilai['type'] ?? null) === 'Polygon' && is_array($nilai['coordinates'][0] ?? null)
            ? $nilai['coordinates'][0]
            : null;

        if ($ring === null) {
            return [null, 'bukan GeoJSON Polygon'];
        }

        $titik = [];
        foreach (array_values($ring) as $i => $posisi) {
            // GeoJSON boleh menyertakan ketinggian sebagai elemen ketiga; diabaikan.
            if (! is_array($posisi) || ! is_numeric($posisi[0] ?? null) || ! is_numeric($posisi[1] ?? null)) {
                return [null, 'titik ke-'.($i + 1).' bukan [longitude, latitude]'];
            }

            [$lng, $lat] = [(float) $posisi[0], (float) $posisi[1]];

            if ($lng < -180 || $lng > 180 || $lat < -90 || $lat > 90) {
                return [null, 'titik ke-'.($i + 1).' di luar rentang koordinat'];
            }

            $titik[] = [$lat, $lng];
        }

        $titik = Poligon::normalisasi($titik);

        if (count($titik) < 3) {
            return [null, 'kurang dari 3 titik'];
        }

        if (Poligon::berpotonganSendiri($titik)) {
            return [null, 'sisi-sisinya saling memotong'];
        }

        return [$titik, null];
    }

    /**
     * [[lat, lng], ...] -> GeoJSON Polygon (posisi [lng, lat], ring ditutup).
     *
     * @param  list<array{0: float, 1: float}>|null  $titik
     * @return array{type: 'Polygon', coordinates: list<list<array{0: float, 1: float}>>}|null
     */
    public static function keGeoJson(?array $titik): ?array
    {
        if ($titik === null || $titik === []) {
            return null;
        }

        $ring = array_map(fn (array $t) => [$t[1], $t[0]], $titik);
        $ring[] = $ring[0];

        return ['type' => 'Polygon', 'coordinates' => [$ring]];
    }

    /** @return array<string, mixed> */
    public function keApi(): array
    {
        return [
            'id' => $this->id,
            'kode_bangunan' => $this->kode,
            'nama_bangunan' => $this->nama,
            'unit_id' => $this->unitId,
            'unit' => $this->unitId === null ? null : [
                'id' => $this->unitId,
                'kode_unit' => $this->unitKode,
                'nama_unit' => $this->unitNama,
                'jenjang' => $this->unitJenjang,
            ],
            'jumlah_lantai' => $this->jumlahLantai,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'area' => self::keGeoJson($this->area),
            'kondisi' => $this->kondisi,
            'keterangan' => $this->keterangan,
        ];
    }
}
