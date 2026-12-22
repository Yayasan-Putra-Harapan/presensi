<?php

namespace App\Services\Deteksi;

use App\Models\IndikasiTitipAbsen;
use App\Models\Presensi;
use App\Models\RiwayatDeteksi;
use App\Services\Presensi\Geo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Titip absen (aturan, bukan ML; PLAN SiBoard 4.9): dua presensi pegawai berbeda pada tanggal sama,
 * berselisih ≤ T detik dan berjarak ≤ D meter. Pola khasnya: satu orang memegang dua HP / dua akun
 * dan menekan presensi berturut-turut di tempat yang sama.
 *
 * Dikelompokkan per tanggal (bukan per sesi) karena sesi pegawai dibuat per unit, padahal dua unit
 * bisa berbagi gedung. Jendela geser setelah diurutkan per waktu: O(n·k), k = presensi dalam T detik.
 */
final class DeteksiTitipAbsen
{
    public function jalankan(CarbonImmutable $senin, RiwayatDeteksi $riwayat): void
    {
        $jarakMaks = (float) config('presensi.deteksi.titip_absen.jarak_meter', 2);
        $selisihMaks = (int) config('presensi.deteksi.titip_absen.selisih_detik', 60);
        $minggu = $senin->format('Y-m-d');

        $presensi = Presensi::query()
            ->whereBetween('tanggal', [$minggu, $senin->addDays(6)->format('Y-m-d')])
            ->orderBy('waktu')
            ->orderBy('id')
            ->toBase()
            ->get(['id', 'user_id', 'tanggal', 'waktu', 'latitude', 'longitude']);
        $riwayat->jumlah_presensi = $presensi->count();

        $pasangan = [];
        foreach ($presensi->groupBy(fn (object $p) => substr((string) $p->tanggal, 0, 10)) as $tanggal => $hari) {
            $baris = $hari->map(fn (object $p) => [
                'id' => (int) $p->id,
                'user_id' => (int) $p->user_id,
                't' => CarbonImmutable::parse((string) $p->waktu)->getTimestamp(),
                'lat' => (float) $p->latitude,
                'lng' => (float) $p->longitude,
            ])->values()->all();

            $n = count($baris);
            for ($i = 0; $i < $n; $i++) {
                $a = $baris[$i];
                for ($j = $i + 1; $j < $n && $baris[$j]['t'] - $a['t'] <= $selisihMaks; $j++) {
                    $b = $baris[$j];
                    if ($a['user_id'] === $b['user_id']) {
                        continue;
                    }
                    $jarak = Geo::jarakMeter($a['lat'], $a['lng'], $b['lat'], $b['lng']);
                    if ($jarak <= $jarakMaks) {
                        $pasangan[] = [
                            'minggu_mulai' => $minggu,
                            'tanggal' => (string) $tanggal,
                            'presensi_a_id' => $a['id'],
                            'presensi_b_id' => $b['id'],
                            'user_a_id' => $a['user_id'],
                            'user_b_id' => $b['user_id'],
                            'jarak_meter' => round($jarak, 2),
                            'selisih_detik' => $b['t'] - $a['t'],
                        ];
                    }
                }
            }
        }

        DB::transaction(function () use ($pasangan, $minggu, $riwayat) {
            $kunci = [];
            foreach ($pasangan as $p) {
                $baris = IndikasiTitipAbsen::query()->firstOrNew(['presensi_a_id' => $p['presensi_a_id'], 'presensi_b_id' => $p['presensi_b_id']]);
                $baris->fill([...$p, 'riwayat_deteksi_id' => $riwayat->id])->save();
                $kunci[] = $baris->id;
            }

            IndikasiTitipAbsen::query()
                ->whereDate('minggu_mulai', $minggu)
                ->whereNotIn('id', $kunci)
                ->whereNull('tinjauan')
                ->delete();
        });

        $riwayat->jumlah_diproses = count($pasangan);
        $riwayat->jumlah_anomali = count($pasangan);
        $riwayat->pesan = count($pasangan).' pasangan presensi berjarak ≤ '.rtrim(rtrim(number_format($jarakMaks, 1, ',', ''), '0'), ',')." m dan berselisih ≤ {$selisihMaks} detik.";
    }
}
