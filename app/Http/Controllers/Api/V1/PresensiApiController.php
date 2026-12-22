<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Presensi\PresensiRequest;
use App\Models\Presensi;
use App\Services\Presensi\LayananPresensi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Presensi mandiri pegawai (PLAN 4.4). */
class PresensiApiController extends ApiController
{
    public function __construct(private readonly LayananPresensi $presensi) {}

    public function hariIni(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->presensi->hariIni($this->pengguna($request))]);
    }

    public function riwayat(Request $request): JsonResponse
    {
        $bulan = $request->query('bulan');

        return response()->json(['data' => $this->presensi->riwayat($this->pengguna($request), is_string($bulan) ? $bulan : null)]);
    }

    public function store(PresensiRequest $request): JsonResponse
    {
        $hasil = $this->presensi->catat($this->pengguna($request), $request->validated(), $request->userAgent());
        /** @var Presensi $p */
        $p = $hasil->data;

        return $this->pesan($hasil, [
            'id' => $p->id,
            'sesi' => $p->sesi->nama,
            'jenis' => $p->sesi->jenis->value,
            'tanggal' => $p->tanggal->format('Y-m-d'),
            'waktu' => $p->waktu->toIso8601String(),
            'status' => $p->status->value,
            'status_label' => $p->status->label(),
            'gedung' => $p->gedung?->nama,
        ], 201);
    }
}
