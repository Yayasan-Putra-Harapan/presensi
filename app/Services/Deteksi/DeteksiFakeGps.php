<?php

namespace App\Services\Deteksi;

use App\Enums\LabelDeteksi;
use App\Models\DeteksiAnomali;
use App\Models\Presensi;
use App\Models\RiwayatDeteksi;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Fake GPS: kirim presensi satu minggu ke ml-service, simpan skor & label per pegawai (PLAN SiBoard 4.6).
 *
 * Diulang untuk minggu yang sama aman: baris di-upsert per (user_id, minggu_mulai), tinjauan admin
 * tidak ditimpa, dan baris lama tanpa tinjauan yang tidak lagi muncul di hasil dihapus.
 */
final class DeteksiFakeGps
{
    public function __construct(private readonly KlienMl $klien) {}

    public function jalankan(CarbonImmutable $senin, RiwayatDeteksi $riwayat): void
    {
        $presensi = array_values(Presensi::query()
            ->whereBetween('tanggal', [$senin->format('Y-m-d'), $senin->addDays(6)->format('Y-m-d')])
            ->orderBy('id')
            ->toBase()
            ->get(['user_id', 'waktu', 'latitude', 'longitude', 'gedung_id'])
            ->map(fn (object $p) => [
                'user_id' => (int) $p->user_id,
                'waktu' => CarbonImmutable::parse((string) $p->waktu)->format('Y-m-d\TH:i:s'),
                'latitude' => (float) $p->latitude,
                'longitude' => (float) $p->longitude,
                'gedung_id' => $p->gedung_id === null ? null : (int) $p->gedung_id,
            ])
            ->all());

        $riwayat->jumlah_presensi = count($presensi);
        if ($presensi === []) {
            $riwayat->pesan = 'Tidak ada presensi pada minggu ini.';

            return;
        }

        $minPresensi = (int) config('presensi.deteksi.min_presensi', 3);
        $balasan = $this->klien->deteksi($senin, $minPresensi, $presensi);
        $riwayat->model_versi = $balasan['model_versi'];

        DB::transaction(function () use ($senin, $balasan, $riwayat) {
            $minggu = $senin->format('Y-m-d');
            $userIds = [];

            foreach ($balasan['hasil'] as $h) {
                $userIds[] = $h['user_id'];
                $label = LabelDeteksi::from($h['label']);
                $baris = DeteksiAnomali::query()->firstOrNew(['user_id' => $h['user_id'], 'minggu_mulai' => $minggu]);
                $baris->fill([
                    'jumlah_presensi' => $h['jumlah_presensi'],
                    'var_lat' => $h['var_lat'],
                    'var_lon' => $h['var_lon'],
                    'f_lat' => $h['f_lat'],
                    'f_lon' => $h['f_lon'],
                    'simpangan_m' => $h['simpangan_m'],
                    'skor' => $h['skor'],
                    'ambang' => $label === LabelDeteksi::DataKurang ? null : $balasan['ambang'],
                    'eps' => $balasan['eps'],
                    'label' => $label,
                    'model_versi' => $balasan['model_versi'],
                    'riwayat_deteksi_id' => $riwayat->id,
                ]);
                if ($label === LabelDeteksi::Anomali) {
                    $baris->perlu_ditinjau = true;
                }
                $baris->save();
            }

            DeteksiAnomali::query()
                ->whereDate('minggu_mulai', $minggu)
                ->whereNotIn('user_id', $userIds)
                ->whereNull('tinjauan')
                ->delete();

            $this->ambilSampelNormal($minggu);
        });

        $label = collect($balasan['hasil'])->countBy('label');
        $riwayat->jumlah_diproses = count($balasan['hasil']);
        $riwayat->jumlah_anomali = (int) $label->get('anomali', 0);
        $riwayat->jumlah_data_kurang = (int) $label->get('data_kurang', 0);
        $riwayat->pesan = "{$riwayat->jumlah_diproses} pegawai dinilai: {$riwayat->jumlah_anomali} anomali, {$riwayat->jumlah_data_kurang} data kurang.";
    }

    /**
     * Sampel acak baris normal untuk ditinjau (risiko R5): tanpa sampel, anomali yang lolos model tidak
     * pernah terlihat dan recall data riil tidak bisa diperkirakan. Sekali per minggu.
     */
    private function ambilSampelNormal(string $minggu): void
    {
        $normal = DeteksiAnomali::query()->whereDate('minggu_mulai', $minggu)->where('label', LabelDeteksi::Normal);
        if ((clone $normal)->where('perlu_ditinjau', true)->exists()) {
            return;
        }

        $porsi = (float) config('presensi.deteksi.sampel_tinjauan', 0.05);
        $jumlah = (clone $normal)->count();
        if ($porsi <= 0 || $jumlah === 0) {
            return;
        }

        $ambil = max(1, (int) ceil($jumlah * $porsi));
        $ids = (clone $normal)->pluck('id')->shuffle()->take($ambil)->all();
        DeteksiAnomali::query()->whereKey($ids)->update(['perlu_ditinjau' => true]);
    }
}
