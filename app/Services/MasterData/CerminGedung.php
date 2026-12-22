<?php

namespace App\Services\MasterData;

use App\Models\Gedung;
use App\Services\MasterData\Data\BangunanMaster;

/**
 * Menulis bangunan Master Data ke tabel cermin `gedung` (PLAN 4.2 langkah 2). Berbeda dengan SiBoard,
 * aplikasi ini tidak punya poligon lokal: area SELALU mengikuti `bangunan.area` di Master Data.
 *
 *  - area GeoJSON valid -> poligon [[lat, lng], ...]
 *  - area kosong        -> poligon null (gedung tidak bisa dipilih sebagai lokasi sah)
 *  - area rusak         -> diabaikan, poligon lama dipertahankan, dicatat sebagai konflik
 *  - kunci `area` tidak dikirim (Master Data versi lama) -> poligon tidak disentuh
 *  - hilang dari daftar -> dinonaktifkan
 */
final class CerminGedung
{
    public function __construct(private readonly CerminUnit $unit) {}

    public function simpan(BangunanMaster $b, RingkasanSinkron $catat): Gedung
    {
        $gedung = Gedung::query()->where('master_bangunan_id', $b->id)->first() ?? (new Gedung)->forceFill(['master_bangunan_id' => $b->id]);
        $baru = ! $gedung->exists;
        $unitBersarang = $b->unitKode === null || $b->unitId === null ? null : new Data\UnitMaster(
            id: $b->unitId,
            kode: $b->unitKode,
            nama: $b->unitNama ?? $b->unitKode,
            jenjang: $b->unitJenjang,
        );

        $gedung->forceFill([
            'kode' => $b->kode,
            'nama' => $b->nama,
            'unit_id' => $this->unit->idLokal($b->unitId, $unitBersarang),
            'is_active' => true,
        ]);
        $this->terapkanArea($gedung, $b, $catat);
        $areaBerubah = ! $baru && $gedung->isDirty('poligon');
        $berubah = $gedung->isDirty();
        $gedung->synced_at = now();
        $gedung->save();

        if ($areaBerubah) {
            $catat->tambah('area_diperbarui');
        }
        if (! $gedung->punyaArea()) {
            $catat->tambah('tanpa_area');
        }

        $catat->tambah(match (true) {
            $baru => 'dibuat',
            $berubah => 'diperbarui',
            default => 'tetap',
        });

        return $gedung;
    }

    /**
     * Bangunan yang sudah tidak ada di Master Data dinonaktifkan (presensi lama tetap merujuknya).
     *
     * @param  list<int>  $idTerlihat
     */
    public function tandaiYangHilang(array $idTerlihat, RingkasanSinkron $catat): void
    {
        $hilang = Gedung::query()->whereNotIn('master_bangunan_id', $idTerlihat)->where('is_active', true)->get();

        foreach ($hilang as $gedung) {
            $gedung->forceFill(['is_active' => false, 'synced_at' => now()])->save();
            $catat->tambah('hilang');
            $catat->tambah('dinonaktifkan');
        }
    }

    private function terapkanArea(Gedung $gedung, BangunanMaster $b, RingkasanSinkron $catat): void
    {
        if (! $b->areaDikirim) {
            return;
        }

        if ($b->areaGalat !== null) {
            $catat->konflik("Area bangunan {$b->kode} - {$b->nama} (ID Master Data {$b->id}) tidak bisa dipakai: {$b->areaGalat}. Area lama dipertahankan; perbaiki di Master Data.");

            return;
        }

        $gedung->poligon = $b->area;
    }
}
