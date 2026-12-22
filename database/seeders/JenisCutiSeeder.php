<?php

namespace Database\Seeders;

use App\Enums\JatahCutiPer;
use App\Enums\SatuanCuti;
use App\Models\JenisCuti;
use Illuminate\Database\Seeder;

/**
 * MODUL SEMENTARA (PLAN 5.6). Contoh isi awal jenis cuti mengacu UU Ketenagakerjaan; angka final
 * mengikuti peraturan yayasan (R14) dan bisa diubah di Pengaturan → Jenis Cuti. Aman diulang.
 */
class JenisCutiSeeder extends Seeder
{
    public function run(): void
    {
        $jenis = [
            ['kode' => 'tahunan', 'nama' => 'Cuti tahunan', 'jatah' => 12, 'jatah_per' => JatahCutiPer::Periode, 'satuan' => SatuanCuti::HariKerja,
                'masa_kerja_min_bulan' => 12, 'status_kepegawaian' => ['tetap', 'kontrak'], 'wajib_bukti' => false, 'urutan' => 1,
                'keterangan' => 'Contoh: 12 hari kerja per tahun setelah masa kerja 12 bulan. Sesuaikan dengan peraturan yayasan.'],
            ['kode' => 'melahirkan', 'nama' => 'Cuti melahirkan', 'jatah' => 90, 'jatah_per' => JatahCutiPer::Pengajuan, 'satuan' => SatuanCuti::HariKalender,
                'masa_kerja_min_bulan' => 0, 'status_kepegawaian' => null, 'wajib_bukti' => true, 'urutan' => 2,
                'keterangan' => 'Lampirkan surat dokter/bidan.'],
            ['kode' => 'menikah', 'nama' => 'Cuti menikah', 'jatah' => 3, 'jatah_per' => JatahCutiPer::Pengajuan, 'satuan' => SatuanCuti::HariKerja,
                'masa_kerja_min_bulan' => 0, 'status_kepegawaian' => null, 'wajib_bukti' => true, 'urutan' => 3,
                'keterangan' => 'Lampirkan undangan atau surat keterangan.'],
            ['kode' => 'alasan_penting', 'nama' => 'Cuti alasan penting', 'jatah' => 2, 'jatah_per' => JatahCutiPer::Pengajuan, 'satuan' => SatuanCuti::HariKerja,
                'masa_kerja_min_bulan' => 0, 'status_kepegawaian' => null, 'wajib_bukti' => true, 'urutan' => 4,
                'keterangan' => 'Menikahkan/mengkhitankan anak, istri melahirkan, atau keluarga meninggal.'],
        ];

        foreach ($jenis as $j) {
            JenisCuti::query()->updateOrCreate(['kode' => $j['kode']], $j + ['is_active' => true]);
        }
    }
}
