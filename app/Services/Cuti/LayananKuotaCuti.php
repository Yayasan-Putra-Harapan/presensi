<?php

namespace App\Services\Cuti;

use App\Enums\JenisIzin;
use App\Enums\StatusPengajuan;
use App\Exceptions\AksiDitolak;
use App\Models\IzinPegawai;
use App\Models\JenisCuti;
use App\Models\PenyesuaianKuotaCuti;
use App\Models\Unit;
use App\Models\User;
use App\Services\Akses\CakupanPetugas;
use App\Support\Hasil;

/**
 * MODUL SEMENTARA, lihat PLAN 5.6 & 7.5. Halaman Kepegawaian → Kuota Cuti (pegawai × jenis: jatah,
 * terpakai, menunggu, sisa), penyesuaian oleh sdm, tutup periode, dan ekspor untuk dipindah.
 */
final class LayananKuotaCuti
{
    public function __construct(
        private readonly KuotaCutiLokal $kuota,
        private readonly CakupanPetugas $cakupan,
    ) {}

    /**
     * @return array{periode: int, periode_label: string, opsi_periode: list<array{value: string, label: string}>, jenis: list<array{id: int, nama: string, jatah: int|null}>, baris: list<array<string, mixed>>, opsi_unit: list<array{value: string, label: string}>, unit_id: int|null}
     */
    public function tabel(User $petugas, ?int $periode = null, ?int $unitId = null, ?string $cari = null): array
    {
        $periode ??= PeriodeCuti::sekarang();
        $terlihat = $this->cakupan->unitTerlihat($petugas);
        $unit = $unitId !== null && ($terlihat === null || in_array($unitId, $terlihat, true)) ? [$unitId] : $terlihat;

        $pegawai = User::query()->pegawai()->aktif()->with('unit:id,kode')
            ->when($unit !== null, fn ($q) => $q->whereIn('unit_id', $unit))
            ->when(is_string($cari) && trim($cari) !== '', fn ($q) => $q->cari((string) $cari))
            ->orderBy('name')
            ->get();

        $kuota = $this->kuota->hitungBanyak($pegawai, $periode);
        $baris = [];
        foreach ($pegawai as $u) {
            $baris[] = [
                'user' => ['id' => $u->id, 'name' => $u->name, 'nomor_induk' => $u->nomor_induk, 'status_kepegawaian' => $u->status_kepegawaian],
                'unit' => $u->unit?->kode,
                'kuota' => collect($kuota[$u->id] ?? [])->keyBy('jenis_cuti_id')->all(),
            ];
        }

        $sekarang = PeriodeCuti::sekarang();
        $opsiPeriode = [];
        for ($p = $sekarang + 1; $p >= $sekarang - 4; $p--) {
            $opsiPeriode[] = ['value' => (string) $p, 'label' => PeriodeCuti::label($p)];
        }

        return [
            'periode' => $periode,
            'periode_label' => PeriodeCuti::label($periode),
            'opsi_periode' => $opsiPeriode,
            'jenis' => array_values(KuotaCutiLokal::jenisBerkuota()->map(fn (JenisCuti $j) => ['id' => $j->id, 'nama' => $j->nama, 'jatah' => $j->jatah])->all()),
            'baris' => $baris,
            'opsi_unit' => array_values(Unit::query()->aktif()->when($terlihat !== null, fn ($q) => $q->whereKey($terlihat))->urut()->get()
                ->map(fn (Unit $u) => ['value' => (string) $u->id, 'label' => $u->kode])->all()),
            'unit_id' => $unit === [$unitId] ? $unitId : null,
        ];
    }

    /**
     * Riwayat penyesuaian seorang pegawai (terlihat juga oleh pegawai itu sendiri).
     *
     * @return list<array<string, mixed>>
     */
    public function riwayatPenyesuaian(User $pegawai, ?int $periode = null): array
    {
        return array_values(PenyesuaianKuotaCuti::query()
            ->with(['jenisCuti:id,nama', 'pencatat:id,name'])
            ->where('user_id', $pegawai->id)
            ->when($periode !== null, fn ($q) => $q->where('periode', $periode))
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (PenyesuaianKuotaCuti $p) => [
                'id' => $p->id,
                'jenis' => $p->jenisCuti->nama,
                'periode' => $p->periode,
                'periode_label' => PeriodeCuti::label($p->periode),
                'jumlah' => $p->jumlah,
                'alasan' => $p->alasan,
                'oleh' => $p->pencatat?->name,
                'waktu' => $p->created_at?->toIso8601String(),
            ])->all());
    }

    /**
     * Penyesuaian kuota (+/- hari) oleh admin/sdm: sisa tahun lalu, pro-rata, cuti bersama, koreksi.
     *
     * @param  array<string, mixed>  $data  hasil PenyesuaianKuotaRequest
     * @return Hasil<PenyesuaianKuotaCuti>
     */
    public function sesuaikan(User $petugas, array $data): Hasil
    {
        if (! $this->cakupan->pengelola($petugas)) {
            throw AksiDitolak::terlarang('Hanya admin dan bagian SDM yang bisa menyesuaikan kuota cuti.');
        }

        $pegawai = User::query()->pegawai()->findOrFail((int) $data['user_id']);
        $jenis = JenisCuti::query()->findOrFail((int) $data['jenis_cuti_id']);
        if (! $jenis->berkuota()) {
            throw new AksiDitolak("{$jenis->nama} tidak punya kuota per periode.", 422);
        }

        $p = PenyesuaianKuotaCuti::query()->create([
            'user_id' => $pegawai->id,
            'jenis_cuti_id' => $jenis->id,
            'periode' => (int) $data['periode'],
            'jumlah' => (int) $data['jumlah'],
            'alasan' => trim((string) $data['alasan']),
            'dicatat_oleh' => $petugas->id,
        ]);

        $tanda = $p->jumlah > 0 ? '+' : '';

        return new Hasil("Kuota {$jenis->nama} {$pegawai->name} periode ".PeriodeCuti::label($p->periode)." disesuaikan {$tanda}{$p->jumlah} hari.", $p);
    }

    /**
     * Baris CSV (pegawai × jenis berkuota).
     *
     * @return list<list<string|int>>
     */
    public function csv(User $petugas, ?int $periode = null, ?int $unitId = null): array
    {
        $tabel = $this->tabel($petugas, $periode, $unitId);
        $baris = [['Periode', 'Nomor induk', 'Nama', 'Unit', 'Status kepegawaian', 'Jenis cuti', 'Berhak', 'Jatah dasar', 'Penyesuaian', 'Jatah', 'Terpakai', 'Menunggu', 'Sisa']];

        foreach ($tabel['baris'] as $b) {
            foreach ($b['kuota'] as $k) {
                $baris[] = [
                    $k['periode_label'], (string) $b['user']['nomor_induk'], $b['user']['name'], (string) $b['unit'], (string) $b['user']['status_kepegawaian'],
                    $k['nama'], $k['berhak'] ? 'ya' : 'belum', $k['jatah_dasar'], $k['penyesuaian'], $k['jatah'], $k['terpakai'], $k['menunggu'], $k['sisa'],
                ];
            }
        }

        return $baris;
    }

    /**
     * Akhir periode: sisa hangus, atau dibawa paling banyak CUTI_BAWA_SISA_MAKS hari sebagai penyesuaian
     * di periode berikutnya. Aman dijalankan ulang (yang sudah dibawa dilewati).
     *
     * @return array{dibawa: int, pegawai: int, maks: int}
     */
    public function tutupPeriode(int $periode, ?User $petugas = null): array
    {
        $maks = (int) config('presensi.cuti.bawa_sisa_maks', 0);
        if ($maks <= 0) {
            return ['dibawa' => 0, 'pegawai' => 0, 'maks' => 0];
        }

        $alasan = 'Sisa periode '.PeriodeCuti::label($periode).' dibawa';
        $pegawai = User::query()->pegawai()->aktif()->get();
        $dibawa = 0;
        $orang = 0;

        foreach ($this->kuota->hitungBanyak($pegawai, $periode) as $userId => $daftar) {
            $ada = false;
            foreach ($daftar as $k) {
                if ($k['sisa'] <= 0) {
                    continue;
                }
                $sudah = PenyesuaianKuotaCuti::query()
                    ->where(['user_id' => $userId, 'jenis_cuti_id' => $k['jenis_cuti_id'], 'periode' => $periode + 1, 'alasan' => $alasan])
                    ->exists();
                if ($sudah) {
                    continue;
                }

                $jumlah = min($k['sisa'], $maks);
                PenyesuaianKuotaCuti::query()->create([
                    'user_id' => $userId,
                    'jenis_cuti_id' => $k['jenis_cuti_id'],
                    'periode' => $periode + 1,
                    'jumlah' => $jumlah,
                    'alasan' => $alasan,
                    'dicatat_oleh' => $petugas?->id,
                ]);
                $dibawa += $jumlah;
                $ada = true;
            }
            $orang += $ada ? 1 : 0;
        }

        return ['dibawa' => $dibawa, 'pegawai' => $orang, 'maks' => $maks];
    }

    /**
     * Ekspor modul cuti untuk dipindah ke aplikasi lain (PLAN 7.5), dikunci dengan ID Master Data.
     *
     * @return array{dibuat: string, awal_periode: string, jenis_cuti: list<array<string, mixed>>, penyesuaian: list<array<string, mixed>>, cuti_disetujui: list<array<string, mixed>>}
     */
    public function ekspor(): array
    {
        return [
            'dibuat' => now()->toIso8601String(),
            'awal_periode' => (string) config('presensi.cuti.awal_periode'),
            'jenis_cuti' => array_values(JenisCuti::query()->urut()->get()->map(fn (JenisCuti $j) => [
                'kode' => $j->kode,
                'nama' => $j->nama,
                'jatah' => $j->jatah,
                'jatah_per' => $j->jatah_per->value,
                'satuan' => $j->satuan->value,
                'masa_kerja_min_bulan' => $j->masa_kerja_min_bulan,
                'status_kepegawaian' => $j->status_kepegawaian,
                'wajib_bukti' => $j->wajib_bukti,
                'is_active' => $j->is_active,
                'keterangan' => $j->keterangan,
            ])->all()),
            'penyesuaian' => array_values(PenyesuaianKuotaCuti::query()->with(['user:id,master_karyawan_id,name', 'jenisCuti:id,kode'])->orderBy('id')->get()
                ->map(fn (PenyesuaianKuotaCuti $p) => [
                    'master_karyawan_id' => $p->user->master_karyawan_id,
                    'nama' => $p->user->name,
                    'jenis_cuti' => $p->jenisCuti->kode,
                    'periode' => $p->periode,
                    'jumlah' => $p->jumlah,
                    'alasan' => $p->alasan,
                    'dicatat_at' => $p->created_at?->toIso8601String(),
                ])->all()),
            'cuti_disetujui' => array_values(IzinPegawai::query()->with(['user:id,master_karyawan_id,name', 'jenisCuti:id,kode'])
                ->where('jenis', JenisIzin::Cuti->value)
                ->where('status', StatusPengajuan::Disetujui->value)
                ->orderBy('mulai')->get()
                ->map(fn (IzinPegawai $i) => [
                    'master_karyawan_id' => $i->user->master_karyawan_id,
                    'nama' => $i->user->name,
                    'jenis_cuti' => $i->jenisCuti?->kode,
                    'mulai' => $i->mulai->format('Y-m-d'),
                    'sampai' => $i->tanggalTerakhir()->format('Y-m-d'),
                    'jumlah_hari' => $i->jumlah_hari,
                    'rincian_hari' => $i->rincian_hari,
                    'disetujui_at' => $i->diproses_at?->toIso8601String(),
                ])->all()),
        ];
    }
}
