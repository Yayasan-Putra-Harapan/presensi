<?php

namespace App\Http\Controllers\Api\V1;

use App\Services\Kepegawaian\LayananPersetujuan;
use App\Services\Presensi\PantauPresensi;
use App\Services\Presensi\RekapPegawai;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pantau, rekap, dan kotak persetujuan untuk petugas; cakupan dari CakupanPetugas. */
class PetugasApiController extends ApiController
{
    public function pantau(Request $request, PantauPresensi $pantau): JsonResponse
    {
        $tanggal = $request->query('tanggal');
        $unit = $request->query('unit');

        return response()->json(['data' => $pantau->data(
            $this->pengguna($request),
            is_string($tanggal) ? $tanggal : null,
            is_numeric($unit) ? (int) $unit : null,
        )]);
    }

    public function rekap(Request $request, RekapPegawai $rekap): JsonResponse
    {
        $dari = $request->query('dari');
        $sampai = $request->query('sampai');
        $unit = $request->query('unit');
        [$awal, $akhir] = RekapPegawai::rentang(is_string($dari) ? $dari : null, is_string($sampai) ? $sampai : null);

        return response()->json(['data' => $rekap->data($this->pengguna($request), $awal, $akhir, is_numeric($unit) ? (int) $unit : null)]);
    }

    public function persetujuan(Request $request, LayananPersetujuan $persetujuan): JsonResponse
    {
        return response()->json(['data' => $persetujuan->kotak($this->pengguna($request))]);
    }
}
