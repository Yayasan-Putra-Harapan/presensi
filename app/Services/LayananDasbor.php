<?php

namespace App\Services;

use App\Enums\Kehadiran;
use App\Models\Gedung;
use App\Models\RiwayatSinkronisasi;
use App\Models\User;
use App\Services\Akses\CakupanPetugas;
use App\Services\Cuti\SumberKuotaCuti;
use App\Services\Kepegawaian\LayananPersetujuan;
use App\Services\Presensi\LayananPresensi;
use App\Services\Presensi\PantauPresensi;

/**
 * Ringkasan beranda sesuai peran (PLAN 7.1):
 *  - pegawai          : kartu "Presensi hari ini" (Datang/Pulang) + sisa cuti
 *  - penyetuju / kepala unit / sdm / pimpinan: hadir, terlambat, izin, belum hari ini di unitnya +
 *                       pengajuan yang menunggu
 *  - admin            : keadaan data master (gedung tanpa area, sinkron terakhir)
 */
final class LayananDasbor
{
    public function __construct(
        private readonly LayananPresensi $presensi,
        private readonly PantauPresensi $pantau,
        private readonly LayananPersetujuan $persetujuan,
        private readonly SumberKuotaCuti $kuota,
        private readonly CakupanPetugas $cakupan,
    ) {}

    /**
     * @return array{presensi: array<string, mixed>|null, cuti: list<array<string, mixed>>, unit: array<string, mixed>|null, menunggu: int|null, admin: array<string, mixed>|null}
     */
    public function untuk(User $pengguna): array
    {
        $pegawai = $pengguna->wajibPresensi();

        return [
            'presensi' => $pegawai ? $this->presensi->hariIni($pengguna) : null,
            'cuti' => $pegawai ? $this->kuota->ringkasan($pengguna) : [],
            'unit' => $this->cakupan->bolehPantau($pengguna) ? $this->ringkasanUnit($pengguna) : null,
            'menunggu' => $this->cakupan->bolehMembukaPersetujuan($pengguna) ? $this->persetujuan->jumlahMenunggu($pengguna) : null,
            'admin' => $this->cakupan->pengelola($pengguna) ? $this->ringkasanAdmin() : null,
        ];
    }

    /**
     * "Hadir 24/30 · terlambat 3 · izin 2 · belum 1" untuk unit yang terlihat, berdasarkan sesi Datang.
     *
     * @return array<string, mixed>
     */
    private function ringkasanUnit(User $petugas): array
    {
        $data = $this->pantau->data($petugas);
        /** @var array<string, int> $datang */
        $datang = $data['ringkasan']['datang'];

        return [
            'tanggal' => $data['tanggal'],
            'total' => $data['ringkasan']['total'],
            'hadir' => $data['ringkasan']['hadir'],
            'terlambat' => $datang[Kehadiran::Terlambat->value],
            'dinas_luar' => $datang[Kehadiran::DinasLuar->value],
            'berhalangan' => $datang[Kehadiran::Izin->value] + $datang[Kehadiran::Sakit->value] + $datang[Kehadiran::Cuti->value],
            'belum' => $datang[Kehadiran::Belum->value],
            'alpa' => $datang[Kehadiran::Alpa->value],
            'unit' => implode(', ', array_column(is_array($data['opsi_unit']) ? $data['opsi_unit'] : [], 'label')),
            'libur' => $data['libur'],
        ];
    }

    /** @return array<string, mixed> */
    private function ringkasanAdmin(): array
    {
        $gedung = Gedung::query()->where('is_active', true)->get(['id', 'poligon']);
        $terakhir = RiwayatSinkronisasi::query()->latest('id')->first();

        return [
            'pegawai' => User::query()->pegawai()->aktif()->count(),
            'gedung' => $gedung->count(),
            'gedung_tanpa_area' => $gedung->reject(fn (Gedung $g) => $g->punyaArea())->count(),
            'sinkron_terakhir' => $terakhir === null ? null : [
                'status' => $terakhir->status->value,
                'status_label' => $terakhir->status->label(),
                'waktu' => ($terakhir->selesai_at ?? $terakhir->mulai_at)->toIso8601String(),
            ],
        ];
    }
}
