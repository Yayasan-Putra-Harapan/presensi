<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\Presensi\PresensiRequest;
use App\Services\Presensi\LayananPresensi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Presensi Saya: kartu Datang/Pulang hari ini + peta + riwayat bulanan (PLAN 4.4). */
class PresensiController extends WebController
{
    public function __construct(private readonly LayananPresensi $presensi) {}

    public function index(Request $request): Response
    {
        $pengguna = $this->pengguna($request);
        $bulan = $request->query('bulan');

        return Inertia::render('Presensi/Index', [
            'hariIni' => fn () => $this->presensi->hariIni($pengguna),
            'riwayat' => fn () => $this->presensi->riwayat($pengguna, is_string($bulan) ? $bulan : null),
            'peta' => config('presensi.peta'),
            'akurasiMaks' => config('presensi.akurasi_maks_meter'),
        ]);
    }

    public function store(PresensiRequest $request): RedirectResponse
    {
        return $this->berhasil($this->presensi->catat($this->pengguna($request), $request->validated(), $request->userAgent()));
    }
}
