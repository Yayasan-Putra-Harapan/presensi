<?php

namespace App\Services\Presensi;

use App\Enums\KategoriPegawai;
use App\Enums\Kehadiran;
use App\Models\IzinPegawai;
use App\Models\KoreksiKehadiran;
use App\Models\PengajuanKoreksi;
use App\Models\Presensi;
use App\Models\SesiPresensi;

/**
 * Hasil StatusKehadiran untuk satu (pegawai, sesi, tanggal).
 *
 *  - `koreksi`        terisi bila status dari koreksi manual (penanda "manual").
 *  - `izin`           izin disetujui yang menutupi sesi (status izin/sakit/cuti/dinas luar), atau
 *                     pengajuan yang masih menunggu bila `menungguIzin`. Pada presensi GPS yang tetap
 *                     terlambat padahal sudah izin, `berizin` = true (PLAN 5.8 "terlambat (berizin)").
 *  - `pengajuanKoreksi` pengajuan koreksi pegawai yang masih menunggu untuk sesi ini.
 */
final readonly class CatatanKehadiran
{
    public function __construct(
        public string $tanggal,
        public SesiPresensi $sesi,
        public Kehadiran $status,
        public int $unitId,
        public KategoriPegawai $kategori,
        public int $userId,
        public ?Presensi $presensi = null,
        public ?IzinPegawai $izin = null,
        public bool $menungguIzin = false,
        public ?KoreksiKehadiran $koreksi = null,
        public ?PengajuanKoreksi $pengajuanKoreksi = null,
        public int $menitTerlambat = 0,
        public bool $berizin = false,
    ) {}

    /** gps / manual / izin / - (untuk rekap & API integrasi). */
    public function sumber(): string
    {
        return match (true) {
            $this->koreksi !== null => 'manual',
            $this->presensi !== null => 'gps',
            $this->izin !== null && ! $this->menungguIzin => 'izin',
            default => '-',
        };
    }

    /** Jam datang/pulang "06.32" bila ada (presensi GPS, atau jam pada koreksi). */
    public function jam(): ?string
    {
        if ($this->koreksi !== null) {
            return $this->koreksi->jam === null ? null : str_replace(':', '.', substr($this->koreksi->jam, 0, 5));
        }

        return $this->presensi?->waktu->format('H.i');
    }
}
