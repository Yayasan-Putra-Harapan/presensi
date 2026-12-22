<?php

namespace App\Http\Controllers\Web;

use App\Services\Presensi\RekapPegawai;
use App\Support\Csv;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Rekap kehadiran per unit (matriks harian + ringkasan) dan unduhan CSV (PLAN 4.5). */
class RekapController extends WebController
{
    public function __construct(private readonly RekapPegawai $rekap) {}

    public function index(Request $request): Response
    {
        $petugas = $this->pengguna($request);
        [$dari, $sampai] = RekapPegawai::rentang($this->teks($request, 'dari'), $this->teks($request, 'sampai'));
        $unit = $request->query('unit');

        return Inertia::render('Kepegawaian/Rekap', [
            'rekap' => fn () => $this->rekap->data($petugas, $dari, $sampai, is_numeric($unit) ? (int) $unit : null, $this->teks($request, 'q')),
            'filter' => ['dari' => $dari->format('Y-m-d'), 'sampai' => $sampai->format('Y-m-d'), 'unit' => $unit, 'q' => $this->teks($request, 'q')],
        ]);
    }

    public function ekspor(Request $request): StreamedResponse
    {
        [$dari, $sampai] = RekapPegawai::rentang($this->teks($request, 'dari'), $this->teks($request, 'sampai'));
        $unit = $request->query('unit');
        $jenis = $request->query('jenis') === 'harian' ? 'harian' : 'ringkasan';

        return Csv::unduh(
            "rekap-kehadiran-{$jenis}-{$dari->format('Ymd')}-{$sampai->format('Ymd')}.csv",
            $this->rekap->csv($this->pengguna($request), $dari, $sampai, is_numeric($unit) ? (int) $unit : null, $jenis),
        );
    }

    private function teks(Request $request, string $kunci): ?string
    {
        $nilai = $request->query($kunci);

        return is_string($nilai) && $nilai !== '' ? $nilai : null;
    }
}
