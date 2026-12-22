<?php

namespace App\Http\Resources;

use App\Enums\KategoriPegawai;
use App\Models\Gedung;
use App\Models\SesiPresensi;
use App\Models\Unit;
use App\Support\Hari;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Jam kerja (PLAN 5.1). */
class SesiPresensiResource extends JsonResource
{
    public function __construct(private readonly SesiPresensi $sesi)
    {
        parent::__construct($sesi);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $s = $this->sesi;
        $sekarang = now();
        $hariIni = $s->berlakuPada($sekarang) ? $s->keadaan($sekarang) : null;
        $tanggal = $sekarang->format('Y-m-d');

        return [
            'id' => $s->id,
            'nama' => $s->nama,
            'jenis' => $s->jenis->value,
            'jenis_label' => $s->jenis->label(),
            'kategori' => $s->kategori,
            'kategori_label' => implode(', ', array_map(fn (string $k) => KategoriPegawai::tryFrom($k)?->label() ?? $k, $s->kategori)),
            'hari' => Hari::normalisasi($s->hari),
            'hari_label' => $s->labelHari(),
            'jam_mulai' => SesiPresensi::jamPendek($s->jam_mulai),
            'jam_selesai' => SesiPresensi::jamPendek($s->jam_selesai),
            'batas_tepat_waktu' => SesiPresensi::jamPendek($s->batas_tepat_waktu),
            'berlaku_mulai' => $s->berlaku_mulai?->format('Y-m-d'),
            'berlaku_sampai' => $s->berlaku_sampai?->format('Y-m-d'),
            // lampau = sudah berakhir, nanti = belum mulai berlaku
            'masa' => match (true) {
                $s->berlaku_sampai !== null && $s->berlaku_sampai->format('Y-m-d') < $tanggal => 'lampau',
                $s->berlaku_mulai !== null && $s->berlaku_mulai->format('Y-m-d') > $tanggal => 'nanti',
                default => 'berlaku',
            },
            'keterangan' => $s->keterangan,
            'is_active' => $s->is_active,
            'unit' => $this->whenLoaded('unit', fn () => $s->unit->map(fn (Unit $u) => ['id' => $u->id, 'kode' => $u->kode])->values()->all()),
            'gedung' => $this->whenLoaded('gedung', fn () => $s->gedung->map(fn (Gedung $g) => [
                'id' => $g->id,
                'kode' => $g->kode,
                'nama' => $g->nama,
                'unit_id' => $g->unit_id,
                'punya_area' => $g->punyaArea(),
                'bisa_dipakai' => $g->bisaDipakai(),
            ])->values()->all()),
            'presensi_count' => $this->whenCounted('presensi'),
            // Keadaan saat ini bila sesi berlaku hari ini; null = tidak ada jadwal hari ini.
            'hari_ini' => $hariIni?->value,
            'hari_ini_label' => $hariIni?->label(),
        ];
    }
}
