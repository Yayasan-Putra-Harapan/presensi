<?php

namespace App\Models;

use App\Enums\HasilTinjauan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dua presensi pegawai berbeda yang berdekatan dalam jarak dan waktu (aturan, PLAN SiBoard 4.9).
 * a = presensi yang lebih dulu.
 *
 * @property int $id
 * @property CarbonImmutable $minggu_mulai
 * @property CarbonImmutable $tanggal
 * @property int $presensi_a_id
 * @property int $presensi_b_id
 * @property int $user_a_id
 * @property int $user_b_id
 * @property float $jarak_meter
 * @property int $selisih_detik
 * @property HasilTinjauan|null $tinjauan
 * @property string|null $catatan_tinjauan
 * @property int|null $ditinjau_oleh
 * @property CarbonImmutable|null $ditinjau_at
 * @property int|null $riwayat_deteksi_id
 * @property-read Presensi $presensiA
 * @property-read Presensi $presensiB
 * @property-read User $userA
 * @property-read User $userB
 * @property-read User|null $peninjau
 */
#[Table('indikasi_titip_absen')]
#[Fillable(['minggu_mulai', 'tanggal', 'presensi_a_id', 'presensi_b_id', 'user_a_id', 'user_b_id', 'jarak_meter', 'selisih_detik', 'tinjauan', 'catatan_tinjauan', 'ditinjau_oleh', 'ditinjau_at', 'riwayat_deteksi_id'])]
class IndikasiTitipAbsen extends Model
{
    protected function casts(): array
    {
        return [
            'minggu_mulai' => 'date:Y-m-d',
            'tanggal' => 'date:Y-m-d',
            'jarak_meter' => 'float',
            'selisih_detik' => 'integer',
            'tinjauan' => HasilTinjauan::class,
            'ditinjau_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Presensi, $this> */
    public function presensiA(): BelongsTo
    {
        return $this->belongsTo(Presensi::class, 'presensi_a_id');
    }

    /** @return BelongsTo<Presensi, $this> */
    public function presensiB(): BelongsTo
    {
        return $this->belongsTo(Presensi::class, 'presensi_b_id');
    }

    /** @return BelongsTo<User, $this> */
    public function userA(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_a_id');
    }

    /** @return BelongsTo<User, $this> */
    public function userB(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_b_id');
    }

    /** @return BelongsTo<User, $this> */
    public function peninjau(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditinjau_oleh');
    }
}
