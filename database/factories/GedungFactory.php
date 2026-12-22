<?php

namespace Database\Factories;

use App\Models\Gedung;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Gedung cermin Master Data.
 *
 * @extends Factory<Gedung>
 */
class GedungFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'master_bangunan_id' => fake()->unique()->numberBetween(1000, 999_999),
            'kode' => fake()->unique()->bothify('GDG-###'),
            'nama' => 'Gedung '.fake()->unique()->word(),
            'unit_id' => null,
            'poligon' => null,
            'is_active' => true,
            'synced_at' => now(),
        ];
    }

    /** Persegi kecil (±40 m) di sekitar titik tengah, cukup untuk uji geofencing. */
    public function denganArea(float $lat = -7.4245, float $lng = 109.2302, float $setengahSisi = 0.0002): static
    {
        return $this->state(fn () => ['poligon' => [
            [$lat - $setengahSisi, $lng - $setengahSisi],
            [$lat - $setengahSisi, $lng + $setengahSisi],
            [$lat + $setengahSisi, $lng + $setengahSisi],
            [$lat + $setengahSisi, $lng - $setengahSisi],
        ]]);
    }
}
