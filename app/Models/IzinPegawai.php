<?php

namespace App\Models;

use App\Enums\JenisIzin;
use App\Enums\StatusPengajuan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Izin, sakit, cuti, atau dinas luar pegawai (PLAN 5.4). Setelah disetujui, semua sesi yang jendelanya
 * beririsan dengan [mulai, selesai) berstatus sesuai jenisnya (dihitung, tidak disimpan).
 *
 * Penyetuju TIDAK disimpan di sini: dihitung saat kotak Persetujuan dibuka (PLAN 5.5), sehingga
 * pengajuan otomatis pindah bila penyetuju unit diganti.
 *
 * @property int $id
 * @property int $user_id
 * @property JenisIzin $jenis
 * @property int|null $jenis_cuti_id
 * @property CarbonImmutable $mulai
 * @property CarbonImmutable $selesai Eksklusif (cuti: 00.00 sehari setelah tanggal terakhir)
 * @property int|null $jumlah_hari
 * @property array<int, int>|null $rincian_hari Cuti: hari per periode, mis. {"2026": 3} → [2026 => 3]
 * @property string $alasan
 * @property string|null $bukti_path
 * @property StatusPengajuan $status
 * @property string|null $kelompok
 * @property int|null $dibuat_oleh
 * @property int|null $diproses_oleh
 * @property CarbonImmutable|null $diproses_at
 * @property string|null $catatan_proses
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read JenisCuti|null $jenisCuti
 * @property-read User|null $pembuat
 * @property-read User|null $pemroses
 */
#[Table('izin_pegawai')]
#[Fillable(['user_id', 'jenis', 'jenis_cuti_id', 'mulai', 'selesai', 'jumlah_hari', 'rincian_hari', 'alasan', 'bukti_path', 'status', 'kelompok', 'dibuat_oleh', 'diproses_oleh', 'diproses_at', 'catatan_proses'])]
class IzinPegawai extends Model
{
    protected function casts(): array
    {
        return [
            'jenis' => JenisIzin::class,
            'mulai' => 'datetime',
            'selesai' => 'datetime',
            'jumlah_hari' => 'integer',
            'rincian_hari' => 'array',
            'status' => StatusPengajuan::class,
            'diproses_at' => 'datetime',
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
    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dibuat_oleh');
    }

    /** @return BelongsTo<User, $this> */
    public function pemroses(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diproses_oleh');
    }

    /** Tanggal terakhir yang tercakup (selesai eksklusif). */
    public function tanggalTerakhir(): CarbonImmutable
    {
        return $this->selesai->subSecond()->startOfDay();
    }

    /** "Sakit · 3–5 Des 2026" atau "Dinas luar · Sen 7 Des 07.00–11.00". */
    public function labelRentang(): string
    {
        $akhir = $this->selesai->subSecond();

        if ($this->jenis->hariPenuh() || ($this->mulai->format('H:i') === '00:00' && $this->selesai->format('H:i') === '00:00')) {
            return $this->mulai->isSameDay($akhir)
                ? $this->mulai->translatedFormat('D j M Y')
                : $this->mulai->translatedFormat('j M').' – '.$akhir->translatedFormat('j M Y');
        }

        return $this->mulai->isSameDay($akhir)
            ? $this->mulai->translatedFormat('D j M Y').' '.$this->mulai->format('H.i').'–'.$this->selesai->format('H.i')
            : $this->mulai->translatedFormat('j M H.i').' – '.$this->selesai->translatedFormat('j M Y H.i');
    }
}
