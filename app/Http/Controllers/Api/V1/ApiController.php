<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Hasil;
use Illuminate\Http\JsonResponse;

/**
 * Dasar controller REST API v1 (token Sanctum), untuk aplikasi mobile dan sistem lain. Logika sama
 * dengan antarmuka web: app/Services.
 */
abstract class ApiController extends Controller
{
    /**
     * Respons standar untuk aksi yang mengubah data: {"message": "...", "data": ...}.
     *
     * @param  Hasil<mixed>|string  $hasil
     */
    protected function pesan(Hasil|string $hasil, mixed $data = null, int $status = 200): JsonResponse
    {
        $pesan = $hasil instanceof Hasil ? $hasil->pesan : $hasil;
        $data ??= $hasil instanceof Hasil && is_array($hasil->data) ? $hasil->data : null;

        return response()->json(array_filter(['message' => $pesan, 'data' => $data], fn ($v) => $v !== null), $status);
    }
}
