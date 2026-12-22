<?php

namespace App\Http\Controllers\Web;

use App\Enums\StatusSinkronisasi;
use App\Http\Requests\Master\PenggunaRequest;
use App\Http\Requests\Master\RiwayatUnitRequest;
use App\Http\Requests\Master\SinkronisasiRequest;
use App\Http\Resources\PenggunaResource;
use App\Models\RiwayatUnitPegawai;
use App\Models\Unit;
use App\Models\User;
use App\Services\Kepegawaian\LayananPengguna;
use App\Services\MasterData\InfoSinkronisasi;
use App\Services\MasterData\Sinkronisasi;
use App\Services\MasterData\SinkronisasiSedangBerjalan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Master → Pengguna + sinkronisasi Master Data. Ubah: admin; lihat: sdm. */
class PenggunaController extends WebController
{
    public function __construct(private readonly LayananPengguna $layanan) {}

    public function index(Request $request, InfoSinkronisasi $info): Response
    {
        $riwayatId = $request->query('riwayat');

        return Inertia::render('Master/Pengguna', [
            'pengguna' => PenggunaResource::collection($this->layanan->daftar($request->only(['q', 'unit', 'role', 'status', 'sumber', 'wajib']))),
            'filter' => $request->only(['q', 'unit', 'role', 'status', 'sumber', 'wajib']),
            'opsiUnit' => fn () => Unit::query()->urut()->get()->map(fn (Unit $u) => ['value' => (string) $u->id, 'label' => $u->kode])->values()->all(),
            'sinkronisasi' => fn () => $info->ringkas(),
            // Riwayat unit satu pegawai (dialog), dimuat saat diminta.
            'riwayatUnit' => Inertia::optional(fn () => is_numeric($riwayatId)
                ? $this->layanan->riwayatUnit(User::query()->findOrFail((int) $riwayatId))
                : []),
            'bolehUbah' => $this->pengguna($request)->can('kelola-pengguna'),
        ]);
    }

    public function store(PenggunaRequest $request): RedirectResponse
    {
        return $this->berhasil($this->layanan->simpanLokal($request->validated()));
    }

    public function update(PenggunaRequest $request, User $pengguna): RedirectResponse
    {
        return $this->berhasil($this->layanan->perbarui($pengguna, $this->pengguna($request), $request->validated()));
    }

    public function destroy(Request $request, User $pengguna): RedirectResponse
    {
        return $this->berhasil($this->layanan->hapus($pengguna, $this->pengguna($request)));
    }

    public function ubahRiwayatUnit(RiwayatUnitRequest $request, User $pengguna, RiwayatUnitPegawai $riwayat): RedirectResponse
    {
        return $this->berhasil($this->layanan->ubahRiwayatUnit($pengguna, $riwayat, $request->validated()));
    }

    public function sinkronkan(SinkronisasiRequest $request, Sinkronisasi $sinkronisasi): RedirectResponse
    {
        try {
            $riwayat = $sinkronisasi->jalankan($request->bagian(), 'manual', $this->pengguna($request));
        } catch (SinkronisasiSedangBerjalan $e) {
            return $this->gagal($e->getMessage());
        }

        return $riwayat->status === StatusSinkronisasi::Sukses
            ? $this->berhasil("Sinkronisasi selesai. {$riwayat->pesan}")
            : $this->gagal("Sinkronisasi gagal: {$riwayat->pesan}");
    }
}
