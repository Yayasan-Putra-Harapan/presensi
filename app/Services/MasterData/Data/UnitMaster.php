<?php

namespace App\Services\MasterData\Data;

/**
 * Satu unit dari GET /units Master Data (UnitResource), atau objek `unit` yang ikut di
 * KaryawanResource/BangunanResource/UserResource. `kepala_sekolah` (teks bebas) sengaja tidak dibaca
 * karena tidak bisa dipakai menentukan penyetuju (M5).
 */
final readonly class UnitMaster
{
    public function __construct(
        public int $id,
        public string $kode,
        public string $nama,
        public ?string $jenjang,
        public bool $aktif = true,
    ) {}

    /** @param array<mixed> $data */
    public static function dariApi(array $data): self
    {
        return new self(
            id: Baca::angkaWajib($data, 'id', 'unit'),
            kode: strtoupper(Baca::teksWajib($data, 'kode_unit', 'unit')),
            nama: Baca::teks($data, 'nama_unit') ?? Baca::teksWajib($data, 'kode_unit', 'unit'),
            jenjang: ($j = Baca::teks($data, 'jenjang')) === null ? null : strtoupper($j),
            aktif: Baca::bool($data, 'is_aktif', true),
        );
    }

    /**
     * Objek `unit` bersarang; null bila tidak ada atau tidak lengkap.
     *
     * @param  array<mixed>|null  $data
     */
    public static function dariObjek(?array $data): ?self
    {
        if ($data === null || Baca::angka($data, 'id') === null || Baca::teks($data, 'kode_unit') === null) {
            return null;
        }

        return self::dariApi($data);
    }

    /** @return array<string, mixed> */
    public function keApi(): array
    {
        return [
            'id' => $this->id,
            'kode_unit' => $this->kode,
            'nama_unit' => $this->nama,
            'jenjang' => $this->jenjang,
            'is_aktif' => $this->aktif,
        ];
    }
}
