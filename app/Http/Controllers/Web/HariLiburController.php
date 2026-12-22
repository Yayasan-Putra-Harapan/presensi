<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\Presensi\HariLiburRequest;
use App\Models\HariLibur;
use App\Models\Unit;
use App\Services\Presensi\LayananHariLibur;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Pengaturan → Hari Libur, per unit atau semua unit. */
class HariLiburController extends WebController
{
    public function __construct(private readonly LayananHariLibur $layanan) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Pengaturan/HariLibur', [
            'libur' => fn () => $this->layanan->daftar()->map(fn (HariLibur $l) => [
                'id' => $l->id,
                'mulai' => $l->mulai->format('Y-m-d'),
                'selesai' => $l->selesai->format('Y-m-d'),
                'keterangan' => $l->keterangan,
                'unit_ids' => $l->unit->pluck('id')->map(fn ($v) => (string) $v)->values()->all(),
                'unit_label' => $l->semuaUnit() ? 'Semua unit' : $l->unit->pluck('kode')->implode(', '),
                'lewat' => $l->selesai->format('Y-m-d') < now()->format('Y-m-d'),
            ])->values()->all(),
            'opsiUnit' => fn () => Unit::query()->aktif()->urut()->get()->map(fn (Unit $u) => ['value' => (string) $u->id, 'label' => $u->kode])->values()->all(),
            'bolehUbah' => $this->pengguna($request)->can('kelola-pengaturan'),
        ]);
    }

    public function store(HariLiburRequest $request): RedirectResponse
    {
        return $this->berhasil($this->layanan->simpan($request->validated()));
    }

    public function update(HariLiburRequest $request, HariLibur $libur): RedirectResponse
    {
        return $this->berhasil($this->layanan->perbarui($libur, $request->validated()));
    }

    public function destroy(HariLibur $libur): RedirectResponse
    {
        return $this->berhasil($this->layanan->hapus($libur));
    }
}
