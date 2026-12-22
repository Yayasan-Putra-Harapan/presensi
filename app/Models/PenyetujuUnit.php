<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * MODUL SEMENTARA (PLAN 5.5 & 7.5): pegawai yang ditunjuk menyetujui izin, cuti, dan pengajuan koreksi
 * pegawai satu unit. Hanya dibaca lewat App\Services\Persetujuan.
 *
 * @property int $id
 * @property int $unit_id
 * @property int $user_id
 * @property string|null $keterangan
 * @property-read Unit $unit
 * @property-read User $user
 */
#[Table('penyetuju_unit')]
#[Fillable(['unit_id', 'user_id', 'keterangan'])]
class PenyetujuUnit extends Model
{
    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
