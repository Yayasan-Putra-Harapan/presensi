<?php

namespace App\Models;

use App\Enums\JenisSesi;
use App\Enums\KategoriPegawai;
use App\Enums\KeadaanSesi;
use App\Support\Hari;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Jam kerja: jendela presensi datang ATAU pulang untuk kategori & unit tertentu (PLAN 5.1).
 *
 * Jendela 06.15–07.30 dibuka pukul 06.15:00 dan ditutup tepat pukul 07.30:00. Batas tepat waktu dibaca
 * "sampai pukul": batas 06.45 berarti presensi s.d. 06.45:59 masih tepat waktu. Jendela tidak melewati
 * tengah malam (jam_selesai > jam_mulai); shift malam baru Tahap 2.
 *
 * Masa berlaku (berlaku_mulai/berlaku_sampai) dipakai saat jam kerja berubah: sesi lama ditutup, sesi
 * baru dibuat, sehingga rekap lama tetap dihitung dengan jam lama.
 *
 * @property int $id
 * @property string $nama
 * @property JenisSesi $jenis
 * @property list<string> $kategori nilai KategoriPegawai
 * @property list<int> $hari ISO-8601, 1 = Senin ... 7 = Minggu
 * @property string $jam_mulai HH:MM:SS
 * @property string $jam_selesai HH:MM:SS
 * @property string|null $batas_tepat_waktu HH:MM:SS
 * @property CarbonImmutable|null $berlaku_mulai
 * @property CarbonImmutable|null $berlaku_sampai
 * @property bool $is_active
 * @property string|null $keterangan
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Collection<int, Unit> $unit
 * @property-read Collection<int, Gedung> $gedung
 * @property-read int|null $presensi_count
 */
#[Table('sesi_presensi')]
#[Fillable(['nama', 'jenis', 'kategori', 'hari', 'jam_mulai', 'jam_selesai', 'batas_tepat_waktu', 'berlaku_mulai', 'berlaku_sampai', 'is_active', 'keterangan'])]
class SesiPresensi extends Model
{
    protected function casts(): array
    {
        return [
            'jenis' => JenisSesi::class,
            'kategori' => 'array',
            'hari' => 'array',
            'berlaku_mulai' => 'date:Y-m-d',
            'berlaku_sampai' => 'date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Unit yang pegawainya wajib mengikuti sesi ini (minimal satu).
     *
     * @return BelongsToMany<Unit, $this>
     */
    public function unit(): BelongsToMany
    {
        return $this->belongsToMany(Unit::class, 'sesi_presensi_unit');
    }

    /**
     * Gedung yang poligonnya sah untuk presensi sesi ini.
     *
     * @return BelongsToMany<Gedung, $this>
     */
    public function gedung(): BelongsToMany
    {
        return $this->belongsToMany(Gedung::class, 'gedung_sesi_presensi');
    }

    /** @return HasMany<Presensi, $this> */
    public function presensi(): HasMany
    {
        return $this->hasMany(Presensi::class);
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function aktif(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function urutJam(Builder $query): void
    {
        $query->orderBy('jam_mulai')->orderBy('nama');
    }

    /* ------------------------------------------------------------------ aturan berlaku */

    public function untukKategori(?KategoriPegawai $kategori): bool
    {
        return $kategori !== null && in_array($kategori->value, $this->kategori, true);
    }

    /** Butuh relasi `unit` termuat. */
    public function untukUnit(?int $unitId): bool
    {
        return $unitId !== null && $this->unit->contains('id', $unitId);
    }

    /** Sesi aktif, tanggal itu di dalam masa berlaku, dan harinya termasuk hari berlaku. */
    public function berlakuPada(CarbonInterface $tanggal): bool
    {
        $hari = $tanggal->format('Y-m-d');

        return $this->is_active
            && ($this->berlaku_mulai === null || $this->berlaku_mulai->format('Y-m-d') <= $hari)
            && ($this->berlaku_sampai === null || $this->berlaku_sampai->format('Y-m-d') >= $hari)
            && in_array($tanggal->dayOfWeekIso, array_map('intval', $this->hari), true);
    }

    /* ------------------------------------------------------------------ waktu */

    /**
     * Saat dibuka dan saat ditutup (eksklusif) pada tanggal tertentu.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function jendela(CarbonInterface $tanggal): array
    {
        $hari = $tanggal->format('Y-m-d');

        return [
            CarbonImmutable::parse("{$hari} {$this->jam_mulai}", $tanggal->getTimezone()),
            CarbonImmutable::parse("{$hari} {$this->jam_selesai}", $tanggal->getTimezone()),
        ];
    }

    /** Keadaan jendela pada saat tertentu (tanggal diambil dari $waktu itu sendiri). */
    public function keadaan(CarbonInterface $waktu): KeadaanSesi
    {
        [$buka, $tutup] = $this->jendela($waktu);

        return match (true) {
            $waktu->lessThan($buka) => KeadaanSesi::BelumDibuka,
            $waktu->lessThan($tutup) => KeadaanSesi::Dibuka,
            default => KeadaanSesi::Ditutup,
        };
    }

    /** Batas tepat waktu pada tanggal $waktu (detik ke-0 menit batas); null bila sesi tanpa batas. */
    public function batasPada(CarbonInterface $waktu): ?CarbonImmutable
    {
        return $this->batas_tepat_waktu === null
            ? null
            : CarbonImmutable::parse("{$waktu->format('Y-m-d')} {$this->batas_tepat_waktu}", $waktu->getTimezone());
    }

    /** Presensi pada $waktu tepat waktu? Selalu true bila sesi tidak punya batas. */
    public function tepatWaktu(CarbonInterface $waktu): bool
    {
        $batas = $this->batasPada($waktu);

        return $batas === null || $waktu->lessThan($batas->addMinute());
    }

    /**
     * Menit terlambat (PLAN 5.3): floor((waktu − batas) / 60). Batas 06.45: 06.45:59 → 0 (tepat waktu),
     * 06.47:10 → 2. Dihitung, tidak disimpan.
     */
    public function menitTerlambat(CarbonInterface $waktu): int
    {
        $batas = $this->batasPada($waktu);
        if ($batas === null || $this->tepatWaktu($waktu)) {
            return 0;
        }

        return intdiv((int) $batas->diffInSeconds($waktu, true), 60);
    }

    /** "06:15:00" → "06:15". */
    public static function jamPendek(?string $jam): ?string
    {
        return $jam === null ? null : substr($jam, 0, 5);
    }

    public function labelHari(): string
    {
        return Hari::label($this->hari);
    }

    /** "06.15–07.30" (penulisan jam bahasa Indonesia). */
    public function labelJam(): string
    {
        return str_replace(':', '.', self::jamPendek($this->jam_mulai).'–'.self::jamPendek($this->jam_selesai));
    }

    /** "SD, SMP" (butuh relasi `unit`). */
    public function labelUnit(): string
    {
        return $this->unit->pluck('kode')->implode(', ');
    }
}
