<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\Pengaturan\PenyesuaianKuotaRequest;
use App\Models\User;
use App\Services\Akses\CakupanPetugas;
use App\Services\Cuti\LayananKuotaCuti;
use App\Support\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** MODUL SEMENTARA (PLAN 5.6, 7.5): Kepegawaian → Kuota Cuti. Ubah: admin & sdm; lihat: sesuai cakupan. */
class KuotaCutiController extends WebController
{
    public function __construct(private readonly LayananKuotaCuti $kuota) {}

    public function index(Request $request, CakupanPetugas $cakupan): Response
    {
        $petugas = $this->pengguna($request);
        $periode = $request->query('periode');
        $unit = $request->query('unit');
        $cari = $request->query('q');
        $pegawai = $request->query('pegawai');

        return Inertia::render('Kepegawaian/KuotaCuti', [
            'kuota' => fn () => $this->kuota->tabel(
                $petugas,
                is_numeric($periode) ? (int) $periode : null,
                is_numeric($unit) ? (int) $unit : null,
                is_string($cari) ? $cari : null,
            ),
            // Riwayat penyesuaian satu pegawai (dialog), dimuat saat diminta.
            'penyesuaian' => Inertia::optional(function () use ($pegawai, $petugas, $cakupan) {
                $u = is_numeric($pegawai) ? User::query()->pegawai()->find((int) $pegawai) : null;
                if ($u === null || ! $cakupan->bolehMelihatUnit($petugas, $u->unit_id)) {
                    return [];
                }

                return $this->kuota->riwayatPenyesuaian($u);
            }),
            'filter' => ['periode' => $periode, 'unit' => $unit, 'q' => $cari],
            'bolehUbah' => $cakupan->pengelola($petugas),
        ]);
    }

    public function penyesuaian(PenyesuaianKuotaRequest $request): RedirectResponse
    {
        return $this->berhasil($this->kuota->sesuaikan($this->pengguna($request), $request->validated()));
    }

    public function ekspor(Request $request): StreamedResponse
    {
        $periode = $request->query('periode');
        $unit = $request->query('unit');
        $baris = $this->kuota->csv($this->pengguna($request), is_numeric($periode) ? (int) $periode : null, is_numeric($unit) ? (int) $unit : null);

        return Csv::unduh('kuota-cuti-'.(is_numeric($periode) ? (int) $periode : now()->year).'.csv', $baris);
    }
}
