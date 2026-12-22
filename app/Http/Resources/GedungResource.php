<?php

namespace App\Http\Resources;

use App\Models\Gedung;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Gedung cermin Master Data (baca-saja). Area diubah di Master Data (menu Bangunan → Area). */
class GedungResource extends JsonResource
{
    public function __construct(private readonly Gedung $gedung)
    {
        parent::__construct($gedung);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $g = $this->gedung;

        return [
            'id' => $g->id,
            'kode' => $g->kode,
            'nama' => $g->nama,
            'unit' => $g->unit === null ? null : ['id' => $g->unit->id, 'kode' => $g->unit->kode, 'nama' => $g->unit->nama],
            'is_active' => $g->is_active,
            'master_bangunan_id' => $g->master_bangunan_id,
            'master_area_url' => $g->urlAreaMaster(),
            'synced_at' => $g->synced_at?->toIso8601String(),
            // [[lat, lng], ...] urutan Leaflet, tanpa titik penutup.
            'poligon' => $g->poligon ?? [],
            'punya_area' => $g->punyaArea(),
            'bisa_dipakai' => $g->bisaDipakai(),
            'jumlah_titik' => count($g->poligon ?? []),
            'sesi_count' => $this->whenCounted('sesiPresensi'),
        ];
    }
}
