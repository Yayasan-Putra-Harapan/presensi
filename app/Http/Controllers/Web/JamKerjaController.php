<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\Presensi\SesiPresensiRequest;
use App\Http\Resources\SesiPresensiResource;
use App\Models\SesiPresensi;
use App\Models\Unit;
use App\Services\Presensi\LayananSesiPresensi;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Pengaturan → Jam Kerja (PLAN 5.1). Ubah: admin & sdm; lihat: pimpinan, penyetuju, kepala unit. */
class JamKerjaController extends WebController
{
    public function __construct(private readonly LayananSesiPresensi $layanan) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Pengaturan/JamKerja', [
            'sesi' => fn () => SesiPresensiResource::collection($this->layanan->daftar())->resolve($request),
            'opsiGedung' => fn () => $this->layanan->opsiGedung(),
            'opsiUnit' => fn () => Unit::query()->aktif()->urut()->get()->map(fn (Unit $u) => ['value' => (string) $u->id, 'label' => $u->kode, 'nama' => $u->nama])->values()->all(),
            'bolehUbah' => $this->pengguna($request)->can('kelola-pengaturan'),
        ]);
    }

    public function store(SesiPresensiRequest $request): RedirectResponse
    {
        return $this->berhasil($this->layanan->simpan($request->validated()));
    }

    public function update(SesiPresensiRequest $request, SesiPresensi $sesi): RedirectResponse
    {
        return $this->berhasil($this->layanan->perbarui($sesi, $request->validated()));
    }

    /** Ganti jam kerja mulai tanggal tertentu: sesi lama diakhiri, sesi baru dibuat. */
    public function ganti(SesiPresensiRequest $request, SesiPresensi $sesi): RedirectResponse
    {
        return $this->berhasil($this->layanan->ganti($sesi, $request->validated()));
    }

    public function destroy(SesiPresensi $sesi): RedirectResponse
    {
        return $this->berhasil($this->layanan->hapus($sesi));
    }
}
