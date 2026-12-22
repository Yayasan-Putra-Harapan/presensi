<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Cermin units Master Data (baca-saja). Unit adalah inti logika presensi: jam kerja, hari libur,
 * penyetuju, dan cakupan kepala unit semuanya per unit (PLAN 1.3).
 *
 * @property int $id
 * @property int $master_unit_id
 * @property string $kode
 * @property string $nama
 * @property string|null $jenjang
 * @property bool $is_active
 * @property CarbonImmutable|null $synced_at
 */
#[Table('unit')]
class Unit extends Model
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'synced_at' => 'datetime',
        ];
    }

    /** @return HasMany<User, $this> */
    public function pegawai(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<Gedung, $this> */
    public function gedung(): HasMany
    {
        return $this->hasMany(Gedung::class);
    }

    /** @return BelongsToMany<SesiPresensi, $this> */
    public function sesiPresensi(): BelongsToMany
    {
        return $this->belongsToMany(SesiPresensi::class, 'sesi_presensi_unit');
    }

    /** @param Builder<Unit> $query */
    #[Scope]
    protected function aktif(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param Builder<Unit> $query */
    #[Scope]
    protected function urut(Builder $query): void
    {
        // Urutan jenjang sekolah, lalu nama.
        $query->orderByRaw("FIELD(jenjang, 'TPA', 'PG', 'TK', 'SD', 'SMP', 'SMA', 'BOARDING') = 0")
            ->orderByRaw("FIELD(jenjang, 'TPA', 'PG', 'TK', 'SD', 'SMP', 'SMA', 'BOARDING')")
            ->orderBy('nama');
    }
}
