<?php

namespace App\Services\Presensi;

use App\Enums\JenisSesi;
use App\Enums\KategoriPegawai;
use App\Models\SesiPresensi;
use Illuminate\Database\Eloquent\Collection;

/** Kewajiban presensi satu pegawai pada satu tanggal: unit & kategorinya hari itu, dan sesinya. */
final readonly class JadwalHari
{
    /**
     * @param  Collection<int, SesiPresensi>  $sesi  urut jam, paling banyak satu per jenis
     */
    public function __construct(
        public string $tanggal,
        public int $unitId,
        public KategoriPegawai $kategori,
        public Collection $sesi,
    ) {}

    public function sesiJenis(JenisSesi $jenis): ?SesiPresensi
    {
        return $this->sesi->first(fn (SesiPresensi $s) => $s->jenis === $jenis);
    }
}
