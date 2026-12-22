<?php

namespace App\Models;

use App\Enums\KategoriPegawai;
use App\Enums\Role;
use App\Enums\StatusMaster;
use App\Services\MasterData\PemetaanPegawai;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;

/**
 * Akun Presensi Pegawai. Ada dua sumber:
 *  - pegawai Master Data (master_karyawan_id terisi): cermin baca-saja dari karyawan Master Data
 *    (guru & karyawan satu tabel). Nama, nomor induk, unit, peran, status kepegawaian, tanggal masuk,
 *    dan status aktif mengikuti Master Data. Kata sandi tidak disimpan: login diteruskan ke Master Data.
 *    Aplikasi ini hanya mengatur `role` (sdm/admin) dan `wajib_presensi`.
 *  - akun lokal (master_karyawan_id NULL): admin IT yayasan, login dengan email & kata sandi lokal.
 *
 * @property int $id
 * @property int|null $master_karyawan_id
 * @property int|null $master_user_id
 * @property string $name
 * @property string|null $nomor_induk
 * @property int|null $unit_id Unit sekarang (unit per tanggal: riwayat_unit_pegawai)
 * @property list<string>|null $peran_master Peran Master Data, mis. ["guru", "kepala_sekolah"]
 * @property KategoriPegawai|null $kategori
 * @property string|null $status_kepegawaian
 * @property CarbonImmutable|null $tanggal_masuk
 * @property Role|null $role
 * @property bool $wajib_presensi
 * @property bool $is_active
 * @property StatusMaster|null $status_master
 * @property CarbonImmutable|null $synced_at
 * @property string|null $email Hanya akun lokal
 * @property CarbonImmutable|null $email_verified_at
 * @property string|null $password Hanya akun lokal
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Unit|null $unit
 */
// Kolom cermin Master Data sengaja tidak fillable: hanya diisi sinkronisasi/login lewat forceFill.
#[Fillable(['name', 'email', 'password', 'role', 'wajib_presensi', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $attributes = [
        'wajib_presensi' => true,
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'kategori' => KategoriPegawai::class,
            'peran_master' => 'array',
            'tanggal_masuk' => 'date:Y-m-d',
            'wajib_presensi' => 'boolean',
            'is_active' => 'boolean',
            'status_master' => StatusMaster::class,
            'synced_at' => 'datetime',
        ];
    }

    /* ------------------------------------------------------------------ Master Data */

    public function dariMaster(): bool
    {
        return $this->master_karyawan_id !== null;
    }

    /**
     * Kolom yang dikelola Master Data dan tidak boleh diubah di aplikasi ini.
     *
     * @return list<string>
     */
    public function kolomTerkunci(): array
    {
        return $this->dariMaster() ? ['name', 'email', 'nomor_induk', 'is_active', 'password'] : [];
    }

    /** Punya salah satu peran Master Data ini (mis. kepala_sekolah). */
    public function punyaPeranMaster(string ...$peran): bool
    {
        return array_intersect($peran, $this->peran_master ?? []) !== [];
    }

    /** Kepala sekolah unitnya (peran MDM `kepala_sekolah`): melihat unitnya, penyetuju bawaan (PLAN 3.1). */
    public function kepalaUnit(): bool
    {
        return $this->dariMaster() && $this->is_active && $this->punyaPeranMaster(PemetaanPegawai::PERAN_KEPALA_SEKOLAH);
    }

    /** Ketua yayasan (peran MDM `ketua_yayasan`): melihat semua unit, penyetuju cadangan. */
    public function pimpinan(): bool
    {
        return $this->dariMaster() && $this->is_active && $this->punyaPeranMaster(PemetaanPegawai::PERAN_KETUA_YAYASAN);
    }

    /** Pegawai yang menjalani presensi (punya kategori dan tidak dibebaskan). */
    public function wajibPresensi(): bool
    {
        return $this->dariMaster() && $this->is_active && $this->wajib_presensi && $this->kategori !== null;
    }

    /* ------------------------------------------------------------------ relasi */

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    /** @return HasMany<RiwayatUnitPegawai, $this> */
    public function riwayatUnit(): HasMany
    {
        return $this->hasMany(RiwayatUnitPegawai::class)->orderByDesc('mulai');
    }

    /* ------------------------------------------------------------------ scope */

    /** @param Builder<User> $query */
    #[Scope]
    protected function aktif(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Pegawai Master Data (bukan akun lokal).
     *
     * @param  Builder<User>  $query
     */
    #[Scope]
    protected function pegawai(Builder $query): void
    {
        $query->whereNotNull('master_karyawan_id');
    }

    /** @param Builder<User> $query */
    #[Scope]
    protected function cari(Builder $query, string $q): void
    {
        $q = trim($q);
        if ($q !== '') {
            $query->where(fn (Builder $w) => $w->where('name', 'like', "%{$q}%")->orWhere('nomor_induk', 'like', "%{$q}%"));
        }
    }

    /* ------------------------------------------------------------------ hak akses */

    public function punyaRole(Role ...$roles): bool
    {
        return $this->role !== null && in_array($this->role, $roles, true);
    }

    /**
     * Akun dengan riwayat presensi/izin tidak boleh dihapus, hanya dinonaktifkan.
     * Setiap tabel baru yang mereferensikan users perlu ditambahkan di sini.
     */
    public function punyaRiwayat(): bool
    {
        $rujukan = [
            'presensi' => ['user_id'],
            'koreksi_kehadiran' => ['user_id', 'dicatat_oleh'],
            'izin_pegawai' => ['user_id'],
            'pengajuan_koreksi' => ['user_id'],
            'penyesuaian_kuota_cuti' => ['user_id'],
        ];

        foreach ($rujukan as $tabel => $kolom) {
            $ada = DB::table($tabel)
                ->where(function ($q) use ($kolom) {
                    foreach ($kolom as $k) {
                        $q->orWhere($k, $this->id);
                    }
                })
                ->exists();

            if ($ada) {
                return true;
            }
        }

        return false;
    }
}
