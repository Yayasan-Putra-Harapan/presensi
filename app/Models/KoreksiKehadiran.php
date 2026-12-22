<?php

namespace App\Models;

use App\Enums\Kehadiran;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Koreksi manual atas status kehadiran satu sesi (PLAN 5.7): oleh petugas langsung, atau hasil pengajuan
 * koreksi pegawai yang disetujui. Mengalahkan presensi GPS & izin. Tidak masuk tabel presensi, jadi
 * tidak ikut deteksi anomali.
 *
 * @property int $id
 * @property int $user_id
 * @property int $sesi_presensi_id
 * @property CarbonImmutable $tanggal
 * @property Kehadiran $status
 * @property string|null $jam HH:MM:SS, jam sebenarnya (informasi)
 * @property string $alasan
 * @property int $dicatat_oleh
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read SesiPresensi $sesi
 * @property-read User $pencatat
 */
#[Table('koreksi_kehadiran')]
#[Fillable(['user_id', 'sesi_presensi_id', 'tanggal', 'status', 'jam', 'alasan', 'dicatat_oleh'])]
class KoreksiKehadiran extends Model
{
    /** Status yang boleh dipilih petugas. */
    public const STATUS = [Kehadiran::Hadir, Kehadiran::DinasLuar, Kehadiran::Izin, Kehadiran::Sakit, Kehadiran::Cuti, Kehadiran::Alpa];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date:Y-m-d',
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

    /** @return BelongsTo<User, $this> */
    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }
}
