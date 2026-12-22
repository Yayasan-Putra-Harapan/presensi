<?php

namespace App\Models;

use App\Enums\HasilTinjauan;
use App\Enums\LabelDeteksi;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Skor isolation forest satu pegawai untuk satu minggu (fitur variansi koordinat, Sub-bab 3.4.5).
 *
 * @property int $id
 * @property int $user_id
 * @property CarbonImmutable $minggu_mulai
 * @property int $jumlah_presensi
 * @property float $var_lat
 * @property float $var_lon
 * @property float $f_lat
 * @property float $f_lon
 * @property float|null $simpangan_m
 * @property float|null $skor
 * @property float|null $ambang
 * @property float|null $eps
 * @property LabelDeteksi $label
 * @property string $model_versi
 * @property bool $perlu_ditinjau
 * @property HasilTinjauan|null $tinjauan
 * @property string|null $catatan_tinjauan
 * @property int|null $ditinjau_oleh
 * @property CarbonImmutable|null $ditinjau_at
 * @property int|null $riwayat_deteksi_id
 * @property-read User $user
 * @property-read User|null $peninjau
 */
#[Table('deteksi_anomali')]
#[Fillable(['user_id', 'minggu_mulai', 'jumlah_presensi', 'var_lat', 'var_lon', 'f_lat', 'f_lon', 'simpangan_m', 'skor', 'ambang', 'eps', 'label', 'model_versi', 'perlu_ditinjau', 'tinjauan', 'catatan_tinjauan', 'ditinjau_oleh', 'ditinjau_at', 'riwayat_deteksi_id'])]
class DeteksiAnomali extends Model
{
    protected function casts(): array
    {
        return [
            'minggu_mulai' => 'date:Y-m-d',
            'var_lat' => 'float',
            'var_lon' => 'float',
            'f_lat' => 'float',
            'f_lon' => 'float',
            'simpangan_m' => 'float',
            'skor' => 'float',
            'ambang' => 'float',
            'eps' => 'float',
            'label' => LabelDeteksi::class,
            'perlu_ditinjau' => 'boolean',
            'tinjauan' => HasilTinjauan::class,
            'ditinjau_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function peninjau(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ditinjau_oleh');
    }
}
