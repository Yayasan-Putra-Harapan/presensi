<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\GedungFactory;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Cermin bangunan Master Data (baca-saja). Poligon selalu berasal dari `bangunan.area` di Master Data
 * (menu Bangunan → Area); aplikasi ini tidak punya editor poligon (PLAN 1.3). Gedung tanpa area tidak
 * bisa dipakai sebagai lokasi sah presensi (M7).
 *
 * @property int $id
 * @property int $master_bangunan_id
 * @property string $kode
 * @property string $nama
 * @property int|null $unit_id
 * @property list<array{0: float, 1: float}>|null $poligon [[lat, lng], ...]
 * @property bool $is_active
 * @property CarbonImmutable|null $synced_at
 * @property-read Unit|null $unit
 */
#[Table('gedung')]
class Gedung extends Model
{
    /** @use HasFactory<GedungFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'poligon' => 'array',
            'is_active' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /**
     * Sesi presensi yang menjadikan gedung ini lokasi sah.
     *
     * @return BelongsToMany<SesiPresensi, $this>
     */
    public function sesiPresensi(): BelongsToMany
    {
        return $this->belongsToMany(SesiPresensi::class, 'gedung_sesi_presensi');
    }

    public function punyaArea(): bool
    {
        return is_array($this->poligon) && count($this->poligon) >= 3;
    }

    /** Bisa dipilih sebagai lokasi sah: aktif dan area sudah digambar di Master Data. */
    public function bisaDipakai(): bool
    {
        return $this->is_active && $this->punyaArea();
    }

    /** Tautan halaman area bangunan ini di Master Data. */
    public function urlAreaMaster(): string
    {
        return config('master_data.web_url')."/bangunan/{$this->master_bangunan_id}/area";
    }
}
