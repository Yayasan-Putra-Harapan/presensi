<?php

namespace App\Services\Presensi;

use App\Enums\JenisSesi;
use App\Enums\Kehadiran;
use App\Models\HariLibur;
use App\Models\KoreksiKehadiran;
use App\Models\Unit;
use App\Models\User;
use App\Services\Akses\CakupanPetugas;
use App\Services\Kepegawaian\RiwayatUnit;
use Carbon\CarbonImmutable;

/**
 * Pantau kehadiran pegawai pada satu tanggal (PLAN 4.5): per pegawai, sesi Datang & Pulang, polling
 * 30 detik. Cakupan unit dari CakupanPetugas: admin/sdm/pimpinan semua unit; penyetuju & kepala unit
 * hanya unitnya. Unit pegawai dibaca per tanggal dari riwayat unit.
 */
final class PantauPresensi
{
    public function __construct(
        private readonly JadwalSesi $jadwal,
        private readonly StatusKehadiran $status,
        private readonly RiwayatUnit $riwayat,
        private readonly CakupanPetugas $cakupan,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function data(User $petugas, ?string $tanggal = null, ?int $unitId = null, ?string $cari = null): array
    {
        $sekarang = CarbonImmutable::instance(now());
        $hari = $this->tanggal($tanggal, $sekarang);
        $terlihat = $this->cakupan->unitTerlihat($petugas);
        $opsiUnit = Unit::query()->aktif()->when($terlihat !== null, fn ($q) => $q->whereKey($terlihat))->urut()->get(['id', 'kode', 'nama']);

        // Filter unit hanya di dalam cakupan; unit di luar cakupan diabaikan (bukan dibocorkan).
        $unitDipilih = $unitId !== null && ($terlihat === null || in_array($unitId, $terlihat, true)) ? [$unitId] : $terlihat;

        $pegawai = $this->pegawai($unitDipilih, $hari, $cari);
        $catatan = $this->status->rentangBanyak($pegawai, $hari, $hari, $sekarang);
        $namaUnit = Unit::query()->pluck('kode', 'id');

        $baris = [];
        $jumlah = ['datang' => array_fill_keys(Kehadiran::values(), 0), 'pulang' => array_fill_keys(Kehadiran::values(), 0)];
        foreach ($pegawai as $u) {
            $daftar = $catatan[$u->id] ?? [];
            if ($daftar === []) {
                continue; // tidak wajib hari ini (libur unit, tanpa jam kerja, belum masuk)
            }
            $unit = $daftar[0]->unitId;
            if ($unitDipilih !== null && ! in_array($unit, $unitDipilih, true)) {
                continue;
            }

            $sel = [];
            foreach ($daftar as $c) {
                $sel[$c->sesi->jenis->value] = LayananPresensi::sel($c);
                $jumlah[$c->sesi->jenis->value][$c->status->value]++;
            }

            $baris[] = [
                'user' => ['id' => $u->id, 'name' => $u->name, 'nomor_induk' => $u->nomor_induk, 'kategori' => $daftar[0]->kategori->value],
                'unit' => $namaUnit[$unit] ?? null,
                'datang' => $sel[JenisSesi::Datang->value] ?? null,
                'pulang' => $sel[JenisSesi::Pulang->value] ?? null,
                'boleh_koreksi' => $this->cakupan->bolehKoreksiDiUnit($petugas, $u, $unit, $hari),
            ];
        }

        // Yang perlu perhatian di atas (belum/alpa datang, terlambat); dalam grup urut unit lalu nama.
        $prioritas = ['alpa' => 0, 'belum' => 1, 'terlambat' => 2];
        usort($baris, fn (array $a, array $b) => [$prioritas[$a['datang']['status'] ?? ''] ?? 3, $a['unit'] ?? '~', $a['user']['name']]
            <=> [$prioritas[$b['datang']['status'] ?? ''] ?? 3, $b['unit'] ?? '~', $b['user']['name']]);

        $hadir = 0;
        foreach (Kehadiran::cases() as $k) {
            $hadir += $k->dihitungHadir() ? $jumlah['datang'][$k->value] : 0;
        }

        return [
            'tanggal' => $hari->format('Y-m-d'),
            'tanggal_label' => $hari->translatedFormat('l, j F Y'),
            'hari_ini' => $hari->isSameDay($sekarang),
            'unit_id' => $unitId !== null && $unitDipilih === [$unitId] ? $unitId : null,
            'opsi_unit' => $opsiUnit->map(fn (Unit $u) => ['value' => (string) $u->id, 'label' => $u->kode])->values()->all(),
            'libur' => $this->jadwal->libur($hari)->map(fn (HariLibur $l) => [
                'keterangan' => $l->keterangan,
                'unit' => $l->semuaUnit() ? 'Semua unit' : $l->unit->pluck('kode')->implode(', '),
            ])->values()->all(),
            'ringkasan' => ['total' => count($baris), 'hadir' => $hadir, 'datang' => $jumlah['datang'], 'pulang' => $jumlah['pulang']],
            'baris' => $baris,
            'status_koreksi' => array_map(fn (Kehadiran $k) => ['value' => $k->value, 'label' => $k->label()], KoreksiKehadiran::STATUS),
            'batas_koreksi' => $this->cakupan->tanpaBatasHari($petugas) ? null : CakupanPetugas::batasTanggal($sekarang)->format('Y-m-d'),
        ];
    }

    /**
     * Pegawai wajib presensi yang tercatat di unit itu pada tanggal itu (null = semua unit).
     *
     * @param  list<int>|null  $unit
     * @return list<User>
     */
    private function pegawai(?array $unit, CarbonImmutable $hari, ?string $cari): array
    {
        $query = User::query()->pegawai()->where('wajib_presensi', true)->orderBy('name');
        if ($unit !== null) {
            $query->whereKey($this->riwayat->penggunaDiUnit($unit, $hari, $hari));
        }
        if (is_string($cari) && trim($cari) !== '') {
            $query->cari($cari);
        }

        return array_values($query->get(['id', 'name', 'nomor_induk', 'unit_id', 'kategori', 'tanggal_masuk', 'wajib_presensi', 'master_karyawan_id', 'is_active'])->all());
    }

    private function tanggal(?string $nilai, CarbonImmutable $sekarang): CarbonImmutable
    {
        $hari = is_string($nilai) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) === 1
            ? CarbonImmutable::createFromFormat('!Y-m-d', $nilai, $sekarang->getTimezone())
            : null;

        return $hari instanceof CarbonImmutable && $hari->lessThanOrEqualTo($sekarang) ? $hari : $sekarang->startOfDay();
    }
}
