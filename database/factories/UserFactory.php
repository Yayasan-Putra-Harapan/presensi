<?php

namespace Database\Factories;

use App\Enums\KategoriPegawai;
use App\Enums\Role;
use App\Enums\StatusMaster;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Bawaan: pegawai cermin Master Data (guru, tanpa unit/riwayat). Untuk pegawai dengan unit & riwayat unit,
 * lebih baik pakai sinkronisasi fixture (tests/Concerns/DataPresensi).
 *
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'master_karyawan_id' => fake()->unique()->numberBetween(10_000, 999_999),
            'name' => fake()->name(),
            'nomor_induk' => fake()->unique()->numerify('19##########'),
            'peran_master' => ['guru'],
            'kategori' => KategoriPegawai::Guru,
            'status_kepegawaian' => 'tetap',
            'tanggal_masuk' => '2015-07-01',
            'role' => null,
            'wajib_presensi' => true,
            'is_active' => true,
            'status_master' => StatusMaster::Aktif,
            'email' => null,
            'password' => null,
            'synced_at' => now(),
        ];
    }

    /** Akun admin lokal (IT yayasan): email & kata sandi lokal, tidak presensi. */
    public function admin(): static
    {
        return $this->state(fn () => [
            'master_karyawan_id' => null,
            'nomor_induk' => null,
            'peran_master' => null,
            'kategori' => null,
            'status_kepegawaian' => null,
            'tanggal_masuk' => null,
            'role' => Role::Admin,
            'wajib_presensi' => false,
            'status_master' => null,
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'synced_at' => null,
        ]);
    }

    public function sdm(): static
    {
        return $this->state(fn () => ['role' => Role::Sdm]);
    }

    public function nonaktif(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
