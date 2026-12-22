<?php

namespace App\Models;

use App\Enums\JenisDeteksi;
use App\Enums\StatusSinkronisasi;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu batch deteksi untuk satu minggu dan satu jenis. Status memakai enum yang sama dengan
 * sinkronisasi (berjalan / sukses / gagal).
 *
 * @property int $id
 * @property JenisDeteksi $jenis
 * @property CarbonImmutable $minggu_mulai
 * @property StatusSinkronisasi $status
 * @property string $pemicu jadwal / perintah / manual
 * @property int|null $dipicu_oleh
 * @property int $jumlah_presensi
 * @property int $jumlah_diproses
 * @property int $jumlah_anomali
 * @property int $jumlah_data_kurang
 * @property string|null $model_versi
 * @property string|null $pesan
 * @property CarbonImmutable $mulai_at
 * @property CarbonImmutable|null $selesai_at
 * @property-read User|null $pemicuPengguna
 */
#[Table('riwayat_deteksi')]
#[Fillable(['jenis', 'minggu_mulai', 'status', 'pemicu', 'dipicu_oleh', 'jumlah_presensi', 'jumlah_diproses', 'jumlah_anomali', 'jumlah_data_kurang', 'model_versi', 'pesan', 'mulai_at', 'selesai_at'])]
class RiwayatDeteksi extends Model
{
    protected function casts(): array
    {
        return [
            'jenis' => JenisDeteksi::class,
            'minggu_mulai' => 'date:Y-m-d',
            'status' => StatusSinkronisasi::class,
            'mulai_at' => 'datetime',
            'selesai_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function pemicuPengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dipicu_oleh');
    }

    public function durasiMs(): ?int
    {
        return $this->selesai_at === null ? null : (int) $this->mulai_at->diffInMilliseconds($this->selesai_at);
    }
}
