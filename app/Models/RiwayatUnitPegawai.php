<?php

namespace App\Models;

use App\Enums\KategoriPegawai;
use App\Enums\SumberRiwayatUnit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Unit & kategori seorang pegawai pada rentang tanggal (inklusif). Dasar "wajib presensi per tanggal"
 * (PLAN 5.2): rekap bulan lalu milik guru yang pindah unit atau sudah keluar tetap benar.
 *
 * @property int $id
 * @property int $user_id
 * @property int $unit_id
 * @property KategoriPegawai $kategori
 * @property CarbonImmutable $mulai
 * @property CarbonImmutable|null $selesai Hari terakhir berlaku; NULL = masih berlaku
 * @property SumberRiwayatUnit $sumber
 * @property string|null $keterangan
 * @property-read User $user
 * @property-read Unit $unit
 */
#[Table('riwayat_unit_pegawai')]
#[Fillable(['user_id', 'unit_id', 'kategori', 'mulai', 'selesai', 'sumber', 'keterangan'])]
class RiwayatUnitPegawai extends Model
{
    protected function casts(): array
    {
        return [
            'kategori' => KategoriPegawai::class,
            'mulai' => 'date:Y-m-d',
            'selesai' => 'date:Y-m-d',
            'sumber' => SumberRiwayatUnit::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function mencakup(CarbonInterface|string $tanggal): bool
    {
        $hari = is_string($tanggal) ? $tanggal : $tanggal->format('Y-m-d');

        return $this->mulai->format('Y-m-d') <= $hari && ($this->selesai === null || $this->selesai->format('Y-m-d') >= $hari);
    }
}
