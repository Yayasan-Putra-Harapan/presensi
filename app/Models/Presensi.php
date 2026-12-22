<?php

namespace App\Models;

use App\Enums\Kehadiran;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu kejadian presensi GPS yang lolos validasi server. Tidak pernah diubah/dihapus dari aplikasi.
 * Bentuknya sama dengan tabel `presensi` SiBoard (kontrak ml-service yang sama, PLAN 10).
 *
 * @property int $id
 * @property int $user_id
 * @property int $sesi_presensi_id
 * @property int|null $gedung_id
 * @property CarbonImmutable $tanggal
 * @property CarbonImmutable $waktu
 * @property CarbonImmutable|null $waktu_perangkat
 * @property float $latitude
 * @property float $longitude
 * @property float|null $akurasi
 * @property Kehadiran $status
 * @property string|null $user_agent
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read SesiPresensi $sesi
 * @property-read Gedung|null $gedung
 */
#[Table('presensi')]
#[Fillable(['user_id', 'sesi_presensi_id', 'gedung_id', 'tanggal', 'waktu', 'waktu_perangkat', 'latitude', 'longitude', 'akurasi', 'status', 'user_agent'])]
class Presensi extends Model
{
    protected function casts(): array
    {
        return [
            'tanggal' => 'date:Y-m-d',
            'waktu' => 'datetime',
            'waktu_perangkat' => 'datetime',
            'latitude' => 'float',
            'longitude' => 'float',
            'akurasi' => 'float',
            'status' => Kehadiran::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<SesiPresensi, $this> */
    public function sesi(): BelongsTo
    {
        return $this->belongsTo(SesiPresensi::class, 'sesi_presensi_id');
    }

    /** @return BelongsTo<Gedung, $this> */
    public function gedung(): BelongsTo
    {
        return $this->belongsTo(Gedung::class);
    }
}
