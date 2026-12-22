<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Kepegawaian\DinasMassalRequest;
use App\Http\Requests\Kepegawaian\IzinPegawaiRequest;
use App\Http\Requests\Kepegawaian\ProsesPengajuanRequest;
use App\Models\IzinPegawai;
use App\Services\Cuti\SumberKuotaCuti;
use App\Services\Kepegawaian\AlurIzinPegawai;
use App\Services\Kepegawaian\LayananIzinPegawai;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Izin, sakit, cuti, dinas luar (PLAN 5.4–5.6). */
class IzinApiController extends ApiController
{
    public function __construct(
        private readonly LayananIzinPegawai $izin,
        private readonly AlurIzinPegawai $alur,
    ) {}

    /** Pengajuan saya + jenis cuti yang bisa diajukan + sisa kuota. */
    public function index(Request $request, SumberKuotaCuti $kuota): JsonResponse
    {
        $u = $this->pengguna($request);

        return response()->json(['data' => [
            'pengajuan' => $this->izin->milik($u),
            'jenis_cuti' => $kuota->jenisUntuk($u),
            'kuota' => $kuota->ringkasan($u),
        ]]);
    }

    public function store(IzinPegawaiRequest $request): JsonResponse
    {
        $hasil = $this->izin->ajukan($this->pengguna($request), $request->validated(), $request->file('bukti'));

        return $this->pesan($hasil, LayananIzinPegawai::ringkas($hasil->data), 201);
    }

    public function update(IzinPegawaiRequest $request, IzinPegawai $izin): JsonResponse
    {
        $hasil = $this->izin->ubah($this->pengguna($request), $izin, $request->validated(), $request->file('bukti'));

        return $this->pesan($hasil, LayananIzinPegawai::ringkas($hasil->data));
    }

    public function proses(ProsesPengajuanRequest $request, IzinPegawai $izin, string $aksi): JsonResponse
    {
        $petugas = $this->pengguna($request);
        $catatan = $request->validated('catatan');

        $hasil = match ($aksi) {
            'batalkan' => $this->izin->batalkan($petugas, $izin),
            'setujui' => $this->alur->setujui($petugas, $izin, is_string($catatan) ? $catatan : null),
            'tolak' => $this->alur->tolak($petugas, $izin, (string) $catatan),
            default => abort(404),
        };

        return $this->pesan($hasil, LayananIzinPegawai::ringkas($hasil->data));
    }

    public function dinas(DinasMassalRequest $request): JsonResponse
    {
        $hasil = $this->izin->dinasMassal($this->pengguna($request), $request->validated(), $request->file('bukti'));

        return $this->pesan($hasil, array_map(fn (IzinPegawai $i) => LayananIzinPegawai::ringkas($i), $hasil->data), 201);
    }

    public function bukti(Request $request, IzinPegawai $izin): Response
    {
        return Storage::disk(LayananIzinPegawai::DISK)->response($this->izin->bukti($this->pengguna($request), $izin));
    }
}
