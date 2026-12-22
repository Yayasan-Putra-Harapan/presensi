<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Kepegawaian\PengajuanKoreksiRequest;
use App\Http\Requests\Kepegawaian\ProsesPengajuanRequest;
use App\Http\Requests\Presensi\KoreksiKehadiranRequest;
use App\Models\PengajuanKoreksi;
use App\Services\Kepegawaian\LayananPengajuanKoreksi;
use App\Services\Presensi\LayananKoreksi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pengajuan koreksi pegawai & koreksi langsung petugas (PLAN 5.7). */
class KoreksiApiController extends ApiController
{
    public function __construct(private readonly LayananPengajuanKoreksi $layanan) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->layanan->milik($this->pengguna($request))]);
    }

    public function store(PengajuanKoreksiRequest $request): JsonResponse
    {
        $hasil = $this->layanan->ajukan($this->pengguna($request), $request->validated(), $request->file('bukti'));

        return $this->pesan($hasil, LayananPengajuanKoreksi::ringkas($hasil->data->load('sesi')), 201);
    }

    public function proses(ProsesPengajuanRequest $request, PengajuanKoreksi $pengajuan, string $aksi): JsonResponse
    {
        $petugas = $this->pengguna($request);
        $catatan = $request->validated('catatan');

        $hasil = match ($aksi) {
            'batalkan' => $this->layanan->batalkan($petugas, $pengajuan),
            'setujui' => $this->layanan->setujui($petugas, $pengajuan, is_string($catatan) ? $catatan : null),
            'tolak' => $this->layanan->tolak($petugas, $pengajuan, (string) $catatan),
            default => abort(404),
        };

        return $this->pesan($hasil, LayananPengajuanKoreksi::ringkas($hasil->data->load('sesi')));
    }

    /** Koreksi langsung oleh petugas (admin, sdm, penyetuju unit). */
    public function langsung(KoreksiKehadiranRequest $request, LayananKoreksi $koreksi): JsonResponse
    {
        $hasil = $koreksi->simpan($this->pengguna($request), $request->validated());

        return $this->pesan($hasil, [
            'id' => $hasil->data->id,
            'status' => $hasil->data->status->value,
            'tanggal' => $hasil->data->tanggal->format('Y-m-d'),
        ]);
    }
}
