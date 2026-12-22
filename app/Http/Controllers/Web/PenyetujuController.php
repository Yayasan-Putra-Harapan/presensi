<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\Pengaturan\PenyetujuUnitRequest;
use App\Models\PenyetujuUnit;
use App\Models\User;
use App\Services\Persetujuan\LayananPenyetuju;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** MODUL SEMENTARA (PLAN 5.5, 7.5): Pengaturan → Penyetuju per unit. */
class PenyetujuController extends WebController
{
    public function __construct(private readonly LayananPenyetuju $layanan) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Pengaturan/Penyetuju', [
            'unit' => fn () => $this->layanan->perUnit(),
            'opsiPegawai' => fn () => User::query()->pegawai()->aktif()->with('unit:id,kode')->orderBy('name')->get()
                ->map(fn (User $u) => ['value' => (string) $u->id, 'label' => $u->name, 'unit' => $u->unit?->kode, 'nomor_induk' => $u->nomor_induk])
                ->values()->all(),
            'bolehUbah' => $this->pengguna($request)->can('kelola-pengaturan'),
        ]);
    }

    public function store(PenyetujuUnitRequest $request): RedirectResponse
    {
        return $this->berhasil($this->layanan->tunjuk($request->validated()));
    }

    public function destroy(PenyetujuUnit $penyetuju): RedirectResponse
    {
        return $this->berhasil($this->layanan->cabut($penyetuju));
    }
}
