<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\Pengaturan\JenisCutiRequest;
use App\Models\JenisCuti;
use App\Services\Cuti\LayananJenisCuti;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** MODUL SEMENTARA (PLAN 5.6, 7.5): Pengaturan → Jenis Cuti. */
class JenisCutiController extends WebController
{
    public function __construct(private readonly LayananJenisCuti $layanan) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Pengaturan/JenisCuti', [
            'jenis' => fn () => $this->layanan->daftar()->map(fn (JenisCuti $j) => [
                'id' => $j->id,
                'kode' => $j->kode,
                'nama' => $j->nama,
                'jatah' => $j->jatah,
                'jatah_per' => $j->jatah_per->value,
                'jatah_per_label' => $j->jatah_per->label(),
                'satuan' => $j->satuan->value,
                'satuan_label' => $j->satuan->label(),
                'masa_kerja_min_bulan' => $j->masa_kerja_min_bulan,
                'status_kepegawaian' => $j->status_kepegawaian ?? [],
                'wajib_bukti' => $j->wajib_bukti,
                'is_active' => $j->is_active,
                'urutan' => $j->urutan,
                'keterangan' => $j->keterangan,
                'berkuota' => $j->berkuota(),
            ])->values()->all(),
            'awalPeriode' => config('presensi.cuti.awal_periode'),
            'bolehUbah' => $this->pengguna($request)->can('kelola-pengaturan'),
        ]);
    }

    public function store(JenisCutiRequest $request): RedirectResponse
    {
        return $this->berhasil($this->layanan->simpan($request->validated()));
    }

    public function update(JenisCutiRequest $request, JenisCuti $jenis): RedirectResponse
    {
        return $this->berhasil($this->layanan->perbarui($jenis, $request->validated()));
    }

    public function destroy(JenisCuti $jenis): RedirectResponse
    {
        return $this->berhasil($this->layanan->hapus($jenis));
    }
}
