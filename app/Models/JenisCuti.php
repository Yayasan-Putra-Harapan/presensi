<?php

namespace App\Models;

use App\Enums\JatahCutiPer;
use App\Enums\SatuanCuti;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * MODUL SEMENTARA (PLAN 5.6 & 7.5): jenis cuti dan jatahnya. Hanya dibaca lewat App\Services\Cuti.
 *
 * @property int $id
 * @property string $kode
 * @property string $nama
 * @property int|null $jatah NULL = tanpa batas
 * @property JatahCutiPer $jatah_per
 * @property SatuanCuti $satuan
 * @property int $masa_kerja_min_bulan
 * @property list<string>|null $status_kepegawaian NULL = semua
 * @property bool $wajib_bukti
 * @property bool $is_active
 * @property int $urutan
 * @property string|null $keterangan
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Table('jenis_cuti')]
#[Fillable(['kode', 'nama', 'jatah', 'jatah_per', 'satuan', 'masa_kerja_min_bulan', 'status_kepegawaian', 'wajib_bukti', 'is_active', 'urutan', 'keterangan'])]
class JenisCuti extends Model
{
    protected function casts(): array
    {
        return [
            'jatah' => 'integer',
            'jatah_per' => JatahCutiPer::class,
            'satuan' => SatuanCuti::class,
            'masa_kerja_min_bulan' => 'integer',
            'status_kepegawaian' => 'array',
            'wajib_bukti' => 'boolean',
            'is_active' => 'boolean',
            'urutan' => 'integer',
        ];
    }

    /** @param Builder<JenisCuti> $query */
    #[Scope]
    protected function aktif(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param Builder<JenisCuti> $query */
    #[Scope]
    protected function urut(Builder $query): void
    {
        $query->orderBy('urutan')->orderBy('nama');
    }

    /** Punya kuota per periode yang dihitung sisanya (mis. cuti tahunan). */
    public function berkuota(): bool
    {
        return $this->jatah !== null && $this->jatah_per === JatahCutiPer::Periode;
    }
}
