<?php

namespace App\Http\Resources\Concerns;

use Carbon\CarbonInterface;

/**
 * Format waktu di seluruh API:
 *   tanggal       -> 'YYYY-MM-DD'
 *   tanggal & jam -> ISO 8601 dengan offset zona waktu, mis. '2026-11-25T08:00:00+07:00'
 */
trait FormatWaktu
{
    protected function tanggal(?CarbonInterface $waktu): ?string
    {
        return $waktu?->format('Y-m-d');
    }

    protected function waktu(?CarbonInterface $waktu): ?string
    {
        return $waktu?->toIso8601String();
    }
}
