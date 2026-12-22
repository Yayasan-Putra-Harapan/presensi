<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * MODUL SEMENTARA (PLAN 5.6 & 7.5): penambahan/pengurangan jatah cuti satu pegawai pada satu periode,
 * mis. sisa tahun lalu yang dibawa, pro-rata pegawai baru, pemotongan cuti bersama.
 *
 * @property int $id
 * @property int $user_id
 * @property int $jenis_cuti_id
 * @property int $periode Tahun awal periode
 * @property int $jumlah +/- hari
 * @property string $alasan
 * @property int|null $dicatat_oleh
 * @property CarbonImmutable|null $created_at
 * @property-read User $user
 * @property-read JenisCuti $jenisCuti
 * @property-read User|null $pencatat
 */
#[Table('penyesuaian_kuota_cuti')]
#[Fillable(['user_id', 'jenis_cuti_id', 'periode', 'jumlah', 'alasan', 'dicatat_oleh'])]
class PenyesuaianKuotaCuti extends Model
{
    protected function casts(): array
    {
        return [
            'periode' => 'integer',
            'jumlah' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<JenisCuti, $this> */
    public function jenisCuti(): BelongsTo
    {
        return $this->belongsTo(JenisCuti::class);
    }

    /** @return BelongsTo<User, $this> */
    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }
}
