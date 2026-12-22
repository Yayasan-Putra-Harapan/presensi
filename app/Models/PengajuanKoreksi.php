<?php

namespace App\Models;

use App\Enums\StatusPengajuan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengajuan koreksi oleh pegawai atas sesi berstatus alpa (lupa presensi, GPS gagal), PLAN 5.7.
 *
 * @property int $id
 * @property int $user_id
 * @property int $sesi_presensi_id
 * @property CarbonImmutable $tanggal
 * @property string|null $jam_klaim HH:MM:SS
 * @property string $alasan
 * @property string|null $bukti_path
 * @property StatusPengajuan $status
 * @property int|null $diproses_oleh
 * @property CarbonImmutable|null $diproses_at
 * @property string|null $catatan_proses
 * @property int|null $koreksi_kehadiran_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read SesiPresensi $sesi
 * @property-read User|null $pemroses
 */
#[Table('pengajuan_koreksi')]
#[Fillable(['user_id', 'sesi_presensi_id', 'tanggal', 'jam_klaim', 'alasan', 'bukti_path', 'status', 'diproses_oleh', 'diproses_at', 'catatan_proses', 'koreksi_kehadiran_id'])]
class PengajuanKoreksi extends Model
{
    protected function casts(): array
    {
        return [
            'tanggal' => 'date:Y-m-d',
            'status' => StatusPengajuan::class,
            'diproses_at' => 'datetime',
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

    /** @return BelongsTo<User, $this> */
    public function pemroses(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diproses_oleh');
    }
}
