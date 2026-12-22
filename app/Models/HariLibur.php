<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Hari libur presensi. Tanpa unit = libur semua unit; dengan unit = libur unit itu saja (mis. ujian SD,
 * SMP tetap masuk). Semua sesi pegawai unit itu pada rentangnya tidak wajib.
 *
 * @property int $id
 * @property CarbonImmutable $mulai
 * @property CarbonImmutable $selesai
 * @property string $keterangan
 * @property-read Collection<int, Unit> $unit
 */
#[Table('hari_libur')]
#[Fillable(['mulai', 'selesai', 'keterangan'])]
class HariLibur extends Model
{
    protected function casts(): array
    {
        return [
            'mulai' => 'date:Y-m-d',
            'selesai' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsToMany<Unit, $this> */
    public function unit(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'hari_libur_unit');
    }

    public function semuaUnit(): bool
    {
        return $this->unit->isEmpty();
    }

    /** Libur untuk unit itu pada tanggal itu? Butuh relasi `unit` termuat. */
    public function berlaku(CarbonInterface|string $tanggal, ?int $unitId): bool
    {
        $hari = is_string($tanggal) ? $tanggal : $tanggal->format('Y-m-d');

        return $this->mulai->format('Y-m-d') <= $hari
            && $this->selesai->format('Y-m-d') >= $hari
            && ($this->semuaUnit() || ($unitId !== null && $this->unit->contains('id', $unitId)));
    }
}
