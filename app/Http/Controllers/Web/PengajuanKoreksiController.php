<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\Kepegawaian\PengajuanKoreksiRequest;
use App\Http\Requests\Kepegawaian\ProsesPengajuanRequest;
use App\Models\PengajuanKoreksi;
use App\Services\Akses\CakupanPetugas;
use App\Services\Kepegawaian\LayananIzinPegawai;
use App\Services\Kepegawaian\LayananPengajuanKoreksi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Pengajuan koreksi lupa presensi / GPS gagal (PLAN 5.7). */
class PengajuanKoreksiController extends WebController
{
    public function __construct(private readonly LayananPengajuanKoreksi $layanan) {}

    public function index(Request $request): Response
    {
        $pengguna = $this->pengguna($request);

        return Inertia::render('Kepegawaian/Koreksi', [
            'pengajuan' => fn () => $this->layanan->milik($pengguna),
            'batas' => CakupanPetugas::batasTanggal()->format('Y-m-d'),
            'batasHari' => CakupanPetugas::batasHari(),
        ]);
    }

    public function store(PengajuanKoreksiRequest $request): RedirectResponse
    {
        return $this->berhasil($this->layanan->ajukan($this->pengguna($request), $request->validated(), $request->file('bukti')));
    }

    /** batalkan (pemilik), setujui / tolak (penyetuju). */
    public function proses(ProsesPengajuanRequest $request, PengajuanKoreksi $pengajuan, string $aksi): RedirectResponse
    {
        $petugas = $this->pengguna($request);
        $catatan = $request->validated('catatan');

        return $this->berhasil(match ($aksi) {
            'batalkan' => $this->layanan->batalkan($petugas, $pengajuan),
            'setujui' => $this->layanan->setujui($petugas, $pengajuan, is_string($catatan) ? $catatan : null),
            'tolak' => $this->layanan->tolak($petugas, $pengajuan, (string) $catatan),
            default => abort(404),
        });
    }

    public function bukti(Request $request, PengajuanKoreksi $pengajuan): HttpResponse
    {
        return Storage::disk(LayananIzinPegawai::DISK)->response($this->layanan->bukti($this->pengguna($request), $pengajuan));
    }
}
