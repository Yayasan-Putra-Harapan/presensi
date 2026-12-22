<?php

namespace App\Http\Controllers\Api\V1\Integrasi;

use App\Http\Controllers\Controller;
use App\Services\Presensi\RekapPegawai;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/v1/integrasi/kehadiran-pegawai?dari=2026-11-01&sampai=2026-11-30&unit=SMP (PLAN 7.3).
 * Untuk Keuangan & BI Dashboard (token aplikasi, bukan akun). Angka sama dengan rekap web karena
 * keduanya memakai RekapPegawai → StatusKehadiran. Dikunci dengan master_karyawan_id.
 */
class KehadiranPegawaiApiController extends Controller
{
    public function index(Request $request, RekapPegawai $rekap): JsonResponse
    {
        $dari = $request->query('dari');
        $sampai = $request->query('sampai');
        $unit = $request->query('unit');
        [$awal, $akhir] = RekapPegawai::rentang(is_string($dari) ? $dari : null, is_string($sampai) ? $sampai : null);

        return response()->json([
            'dari' => $awal->format('Y-m-d'),
            'sampai' => $akhir->format('Y-m-d'),
            'unit' => is_string($unit) && $unit !== '' ? $unit : null,
            'dibuat' => now()->toIso8601String(),
            'data' => $rekap->integrasi($awal, $akhir, is_string($unit) ? $unit : null),
        ]);
    }
}
