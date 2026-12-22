<?php

namespace App\Http\Controllers\Web;

use App\Http\Requests\Kepegawaian\DinasMassalRequest;
use App\Http\Requests\Kepegawaian\IzinPegawaiRequest;
use App\Http\Requests\Kepegawaian\PersingkatCutiRequest;
use App\Http\Requests\Kepegawaian\ProsesPengajuanRequest;
use App\Models\IzinPegawai;
use App\Models\User;
use App\Services\Akses\CakupanPetugas;
use App\Services\Cuti\LayananKuotaCuti;
use App\Services\Cuti\SumberKuotaCuti;
use App\Services\Kepegawaian\AlurIzinPegawai;
use App\Services\Kepegawaian\LayananIzinPegawai;
use App\Services\Persetujuan\PenentuPenyetuju;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Izin & Cuti (PLAN 5.4–5.6): pengajuan sendiri, persetujuan, dinas luar massal, ubah cuti oleh sdm. */
class IzinPegawaiController extends WebController
{
    public function __construct(
        private readonly LayananIzinPegawai $izin,
        private readonly AlurIzinPegawai $alur,
    ) {}

    public function index(Request $request, SumberKuotaCuti $kuota, LayananKuotaCuti $kuotaCuti, CakupanPetugas $cakupan, PenentuPenyetuju $penyetuju): Response
    {
        $pengguna = $this->pengguna($request);
        $pegawai = $pengguna->wajibPresensi();
        $bolehDinas = Gate::forUser($pengguna)->allows('koreksi-langsung');

        return Inertia::render('Kepegawaian/Izin', [
            'pegawai' => $pegawai,
            'pengajuan' => fn () => $pegawai ? $this->izin->milik($pengguna) : [],
            'jenisCuti' => fn () => $pegawai ? $kuota->jenisUntuk($pengguna) : [],
            'kuota' => fn () => $pegawai ? $kuota->ringkasan($pengguna) : [],
            'penyesuaian' => fn () => $pegawai ? $kuotaCuti->riwayatPenyesuaian($pengguna) : [],
            'batasSusulan' => CakupanPetugas::batasTanggal()->format('Y-m-d'),
            // Dinas luar massal: pegawai yang boleh dipilih petugas ini.
            'dinas' => $bolehDinas ? Inertia::optional(fn () => $this->opsiDinas($pengguna, $cakupan, $penyetuju)) : null,
            'bolehDinas' => $bolehDinas,
        ]);
    }

    public function store(IzinPegawaiRequest $request): RedirectResponse
    {
        return $this->berhasil($this->izin->ajukan($this->pengguna($request), $request->validated(), $request->file('bukti')));
    }

    public function update(IzinPegawaiRequest $request, IzinPegawai $izin): RedirectResponse
    {
        return $this->berhasil($this->izin->ubah($this->pengguna($request), $izin, $request->validated(), $request->file('bukti')));
    }

    /** batalkan (pemilik), setujui / tolak (penyetuju). */
    public function proses(ProsesPengajuanRequest $request, IzinPegawai $izin, string $aksi): RedirectResponse
    {
        $petugas = $this->pengguna($request);
        $catatan = $request->validated('catatan');

        return $this->berhasil(match ($aksi) {
            'batalkan' => $this->izin->batalkan($petugas, $izin),
            'setujui' => $this->alur->setujui($petugas, $izin, is_string($catatan) ? $catatan : null),
            'tolak' => $this->alur->tolak($petugas, $izin, (string) $catatan),
            default => abort(404),
        });
    }

    public function dinas(DinasMassalRequest $request): RedirectResponse
    {
        return $this->berhasil($this->izin->dinasMassal($this->pengguna($request), $request->validated(), $request->file('bukti')));
    }

    public function persingkat(PersingkatCutiRequest $request, IzinPegawai $izin): RedirectResponse
    {
        $catatan = $request->validated('catatan');

        return $this->berhasil($this->alur->persingkat($this->pengguna($request), $izin, (string) $request->validated('tanggal_selesai'), is_string($catatan) ? $catatan : null));
    }

    public function hitungUlang(Request $request, IzinPegawai $izin): RedirectResponse
    {
        return $this->berhasil($this->alur->hitungUlang($this->pengguna($request), $izin));
    }

    public function bukti(Request $request, IzinPegawai $izin): HttpResponse
    {
        return Storage::disk(LayananIzinPegawai::DISK)->response($this->izin->bukti($this->pengguna($request), $izin));
    }

    /** @return list<array{value: string, label: string, unit: string|null}> */
    private function opsiDinas(User $petugas, CakupanPetugas $cakupan, PenentuPenyetuju $penyetuju): array
    {
        $unit = $cakupan->pengelola($petugas) ? null : $penyetuju->unitYangDisetujui($petugas);

        return array_values(User::query()->pegawai()->aktif()->where('wajib_presensi', true)
            ->with('unit:id,kode')
            ->when($unit !== null, fn ($q) => $q->whereIn('unit_id', $unit ?? []))
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => ['value' => (string) $u->id, 'label' => $u->name, 'unit' => $u->unit?->kode])
            ->all());
    }
}
