<?php

namespace App\Services;

use App\Enums\JatahCutiPer;
use App\Enums\JenisIzin;
use App\Enums\JenisSesi;
use App\Enums\KategoriPegawai;
use App\Enums\KeadaanSesi;
use App\Enums\Kehadiran;
use App\Enums\Role;
use App\Enums\SatuanCuti;
use App\Enums\StatusMaster;
use App\Enums\StatusPengajuan;
use App\Models\KoreksiKehadiran;
use App\Support\Hari;

/**
 * Nilai tetap (enum) untuk isian pilihan. API: GET /referensi. Web: prop bersama `referensi` yang
 * dikirim sekali per sesi (Inertia shareOnce).
 */
final class Referensi
{
    /** @return array<string, mixed> */
    public static function data(): array
    {
        return [
            'role' => Role::options(),
            // Hari ISO-8601 untuk jam kerja: value "1" = Senin ... "7" = Minggu.
            'hari' => Hari::options(),
            'jenisSesi' => JenisSesi::options(),
            'kategoriPegawai' => KategoriPegawai::options(),
            'keadaanSesi' => KeadaanSesi::options(),
            'kehadiran' => Kehadiran::options(),
            'statusKoreksi' => array_map(fn (Kehadiran $k) => ['value' => $k->value, 'label' => $k->label()], KoreksiKehadiran::STATUS),
            'jenisIzin' => JenisIzin::options(),
            'statusPengajuan' => StatusPengajuan::options(),
            'satuanCuti' => SatuanCuti::options(),
            'jatahCutiPer' => JatahCutiPer::options(),
            'statusMaster' => StatusMaster::options(),
            'batasKoreksiHari' => max(0, (int) config('presensi.batas_koreksi_hari', 2)),
            // Tautan "ubah di Master Data" untuk data yang dikunci.
            'masterData' => ['webUrl' => config('master_data.web_url')],
        ];
    }
}
