<?php

namespace Database\Seeders;

use App\Models\SesiPresensi;
use App\Models\Unit;
use App\Services\Presensi\LayananSesiPresensi;
use Illuminate\Database\Seeder;
use Illuminate\Validation\ValidationException;

/**
 * Contoh jam kerja per unit (PLAN 5.1). Angka riil wajib dikonfirmasi ke tiap unit (PLAN 14 no. 1).
 * Dibuat lewat LayananSesiPresensi, jadi lolos aturan bentrok; lokasi sah = gedung unit yang punya area.
 * Butuh unit & gedung hasil sinkronisasi. Unit yang gedungnya belum punya area di Master Data dilewati dengan
 * peringatan; jalankan ulang setelah areanya digambar. Aman diulang (sesi dengan nama sama dilewati).
 */
class JamKerjaDemoSeeder extends Seeder
{
    private const KETERANGAN = 'Contoh jam kerja; konfirmasi ke unit.';

    public function run(LayananSesiPresensi $layanan): void
    {
        $senJum = [1, 2, 3, 4, 5];
        $senSab = [1, 2, 3, 4, 5, 6];

        $sesi = [
            ['Datang PG/TK', 'datang', ['PG', 'TK'], $senJum, '06:30', '08:00', '07:15'],
            ['Pulang PG/TK', 'pulang', ['PG', 'TK'], $senJum, '11:30', '15:00', null],
        ];
        foreach (['SD', 'SMP', 'SMA'] as $u) {
            $sesi[] = ["Datang {$u}", 'datang', [$u], $senSab, '06:15', '07:30', '06:45'];
            $sesi[] = ["Pulang {$u}", 'pulang', [$u], $senJum, '13:30', '16:30', null];
            $sesi[] = ["Pulang {$u} (Sabtu)", 'pulang', [$u], [6], '11:00', '14:00', null];
        }
        $sesi[] = ['Datang Boarding', 'datang', ['BOARDING'], $senSab, '06:00', '07:30', '07:00'];
        $sesi[] = ['Pulang Boarding', 'pulang', ['BOARDING'], $senSab, '13:00', '17:00', null];

        $unit = Unit::query()->pluck('id', 'kode');
        $dibuat = 0;

        foreach ($sesi as [$nama, $jenis, $kodeUnit, $hari, $mulai, $selesai, $batas]) {
            if (SesiPresensi::query()->where('nama', $nama)->exists()) {
                continue;
            }

            $id = array_values(array_filter(array_map(fn (string $k) => $unit[$k] ?? null, $kodeUnit)));
            if ($id === []) {
                continue;
            }

            try {
                $layanan->simpan([
                    'nama' => $nama,
                    'jenis' => $jenis,
                    'kategori' => ['guru', 'karyawan'],
                    'unit_ids' => $id,
                    'hari' => $hari,
                    'jam_mulai' => $mulai,
                    'jam_selesai' => $selesai,
                    'batas_tepat_waktu' => $batas,
                    'gedung_ids' => [],
                    'keterangan' => self::KETERANGAN,
                    'is_active' => true,
                ]);
                $dibuat++;
            } catch (ValidationException $e) {
                $this->command?->warn("  Lewati {$nama}: ".implode(' ', $e->validator->errors()->all()));
            }
        }

        $this->command?->line("  Jam kerja contoh dibuat: {$dibuat}.");
    }
}
