<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\Presensi\KoreksiKehadiranRequest;
use App\Models\KoreksiKehadiran;
use App\Services\Presensi\LayananKoreksi;
use App\Services\Presensi\PantauPresensi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Pantau hari ini per unit (polling 30 detik) + koreksi langsung (PLAN 4.5, 5.7). */
class PantauController extends WebController
{
    public function index(Request $request, PantauPresensi $pantau): Response
    {
        $petugas = $this->pengguna($request);
        $tanggal = $request->query('tanggal');
        $unit = $request->query('unit');
        $cari = $request->query('q');

        return Inertia::render('Kepegawaian/Pantau', [
            'pantau' => fn () => $pantau->data(
                $petugas,
                is_string($tanggal) ? $tanggal : null,
                is_numeric($unit) ? (int) $unit : null,
                is_string($cari) ? $cari : null,
            ),
            'filter' => ['tanggal' => $tanggal, 'unit' => $unit, 'q' => $cari],
        ]);
    }

    public function koreksi(KoreksiKehadiranRequest $request, LayananKoreksi $koreksi): RedirectResponse
    {
        return $this->berhasil($koreksi->simpan($this->pengguna($request), $request->validated()));
    }

    public function hapusKoreksi(Request $request, KoreksiKehadiran $koreksi, LayananKoreksi $layanan): RedirectResponse
    {
        return $this->berhasil($layanan->hapus($this->pengguna($request), $koreksi));
    }
}
