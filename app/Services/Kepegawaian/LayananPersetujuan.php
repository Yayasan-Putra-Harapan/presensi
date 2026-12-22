<?php

namespace App\Services\Kepegawaian;

use App\Enums\JenisIzin;
use App\Enums\StatusPengajuan;
use App\Models\IzinPegawai;
use App\Models\PengajuanKoreksi;
use App\Models\User;
use App\Services\Akses\CakupanPetugas;
use App\Services\Cuti\PeriodeCuti;
use App\Services\Cuti\SumberKuotaCuti;
use App\Services\Persetujuan\PenentuPenyetuju;
use Carbon\CarbonInterface;

/**
 * Kotak Persetujuan (PLAN 5.5): pengajuan izin/cuti/dinas luar dan koreksi yang menunggu dan boleh
 * diproses petugas ini. Penyetuju dihitung saat kotak dibuka (tidak disimpan di pengajuan), jadi
 * pengajuan otomatis pindah bila penyetuju unit diganti.
 */
final class LayananPersetujuan
{
    /** Batas pengajuan menunggu yang diperiksa sekali buka. */
    private const MAKS = 500;

    public function __construct(
        private readonly CakupanPetugas $cakupan,
        private readonly PenentuPenyetuju $penyetuju,
        private readonly SumberKuotaCuti $kuota,
        private readonly RiwayatUnit $riwayat,
    ) {}

    /**
     * @return array{izin: list<array<string, mixed>>, koreksi: list<array<string, mixed>>, riwayat: list<array<string, mixed>>}
     */
    public function kotak(User $petugas): array
    {
        $izin = [];
        foreach ($this->izinMenunggu($petugas) as $i) {
            $data = LayananIzinPegawai::ringkas($i);
            $data['pemohon'] = $this->pemohon($i->user, $i->mulai);
            $data['tingkat'] = $this->tingkat($petugas, $i->user, $i->mulai);
            if ($i->jenis === JenisIzin::Cuti && $i->jenis_cuti_id !== null) {
                $periode = PeriodeCuti::dari($i->mulai);
                $data['kuota'] = collect($this->kuota->ringkasan($i->user, $periode))->firstWhere('jenis_cuti_id', $i->jenis_cuti_id);
            }
            $izin[] = $data;
        }

        $koreksi = [];
        foreach ($this->koreksiMenunggu($petugas) as $p) {
            $data = LayananPengajuanKoreksi::ringkas($p);
            $data['pemohon'] = $this->pemohon($p->user, $p->tanggal);
            $data['tingkat'] = $this->tingkat($petugas, $p->user, $p->tanggal);
            $koreksi[] = $data;
        }

        return ['izin' => $izin, 'koreksi' => $koreksi, 'riwayat' => $this->riwayat($petugas)];
    }

    /** Jumlah pengajuan menunggu (dasbor, lencana menu). */
    public function jumlahMenunggu(User $petugas): int
    {
        if (! $this->cakupan->bolehMembukaPersetujuan($petugas)) {
            return 0;
        }

        return count($this->izinMenunggu($petugas)) + count($this->koreksiMenunggu($petugas));
    }

    /** @return list<IzinPegawai> */
    private function izinMenunggu(User $petugas): array
    {
        return array_values(IzinPegawai::query()
            ->with(['user', 'jenisCuti:id,nama,satuan', 'pembuat:id,name'])
            ->where('status', StatusPengajuan::Diajukan->value)
            ->oldest('mulai')
            ->limit(self::MAKS)
            ->get()
            ->filter(fn (IzinPegawai $i) => $this->cakupan->bolehMenyetujui($petugas, $i->user, $i->mulai))
            ->all());
    }

    /** @return list<PengajuanKoreksi> */
    private function koreksiMenunggu(User $petugas): array
    {
        return array_values(PengajuanKoreksi::query()
            ->with(['user', 'sesi:id,nama,jenis'])
            ->where('status', StatusPengajuan::Diajukan->value)
            ->oldest('tanggal')
            ->limit(self::MAKS)
            ->get()
            ->filter(fn (PengajuanKoreksi $p) => $this->cakupan->bolehMenyetujui($petugas, $p->user, $p->tanggal))
            ->all());
    }

    /**
     * Yang terakhir diproses: oleh petugas ini, atau semua bila admin/sdm.
     *
     * @return list<array<string, mixed>>
     */
    private function riwayat(User $petugas): array
    {
        $semua = $this->cakupan->pengelola($petugas);
        $selesai = [StatusPengajuan::Disetujui->value, StatusPengajuan::Ditolak->value];

        $izin = IzinPegawai::query()
            ->with(['user:id,name,nomor_induk', 'jenisCuti:id,nama', 'pemroses:id,name', 'pembuat:id,name'])
            ->whereIn('status', $selesai)
            ->whereNotNull('diproses_oleh')
            ->when(! $semua, fn ($q) => $q->where('diproses_oleh', $petugas->id))
            ->latest('diproses_at')
            ->limit(30)
            ->get()
            ->map(fn (IzinPegawai $i) => [
                ...LayananIzinPegawai::ringkas($i),
                'tipe' => 'izin',
                'pemohon' => ['id' => $i->user->id, 'name' => $i->user->name, 'nomor_induk' => $i->user->nomor_induk],
            ]);

        $koreksi = PengajuanKoreksi::query()
            ->with(['user:id,name,nomor_induk', 'sesi:id,nama,jenis', 'pemroses:id,name'])
            ->whereIn('status', $selesai)
            ->when(! $semua, fn ($q) => $q->where('diproses_oleh', $petugas->id))
            ->latest('diproses_at')
            ->limit(30)
            ->get()
            ->map(fn (PengajuanKoreksi $p) => [
                ...LayananPengajuanKoreksi::ringkas($p),
                'tipe' => 'koreksi',
                'pemohon' => ['id' => $p->user->id, 'name' => $p->user->name, 'nomor_induk' => $p->user->nomor_induk],
            ]);

        return array_values($izin->concat($koreksi)
            ->sortByDesc('diproses_at')
            ->take(30)
            ->all());
    }

    /** @return array{id: int, name: string, nomor_induk: string|null, unit: string|null} */
    private function pemohon(User $u, CarbonInterface $tanggal): array
    {
        return [
            'id' => $u->id,
            'name' => $u->name,
            'nomor_induk' => $u->nomor_induk,
            'unit' => $this->riwayat->pada($u, $tanggal)?->unit->kode ?? $u->unit?->kode,
        ];
    }

    /** Dasar petugas memproses: ditunjuk / kepala_sekolah / cadangan / pengelola. */
    private function tingkat(User $petugas, User $pemohon, CarbonInterface $tanggal): string
    {
        $p = $this->penyetuju->penyetujuUntuk($pemohon, $tanggal);
        if ($p['penyetuju']->contains('id', $petugas->id)) {
            return $p['tingkat'];
        }

        return 'pengelola';
    }
}
