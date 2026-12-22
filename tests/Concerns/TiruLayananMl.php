<?php

namespace Tests\Concerns;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Tiruan ml-service (base URL test http://ml.test, token token-ml-uji; phpunit.xml) dengan aturan
 * sederhana yang setara hasil model: presensi < min_presensi → data_kurang, koordinat seminggu persis
 * sama → anomali, selain itu normal. Kontrak balasan sama dengan TA/ml-service (POST /v1/deteksi).
 */
trait TiruLayananMl
{
    protected bool $mlMati = false;

    /** @var list<array<string, mixed>> */
    protected array $permintaanMl = [];

    protected function tiruLayananMl(): void
    {
        Http::fake([
            'ml.test/v1/deteksi' => function (Request $r) {
                if ($this->mlMati) {
                    return Http::failedConnection();
                }
                if ($r->header('Authorization') !== ['Bearer token-ml-uji']) {
                    return Http::response(['detail' => 'Token layanan tidak valid.'], 401);
                }
                $this->permintaanMl[] = $r->data();

                $hasil = collect($r['presensi'])->groupBy('user_id')->map(function ($titik, $userId) use ($r) {
                    $sama = $titik->unique(fn ($t) => $t['latitude'].','.$t['longitude'])->count() === 1;
                    $label = $titik->count() < $r['min_presensi'] ? 'data_kurang' : ($sama ? 'anomali' : 'normal');

                    return [
                        'user_id' => (int) $userId,
                        'jumlah_presensi' => $titik->count(),
                        'var_lat' => $sama ? 0.0 : 4.2e-9,
                        'var_lon' => $sama ? 0.0 : 3.9e-9,
                        'f_lat' => $sama ? -3.0 : 1.62,
                        'f_lon' => $sama ? -3.0 : 1.59,
                        'simpangan_m' => $sama ? 0.0 : 9.8,
                        'skor' => $label === 'data_kurang' ? null : ($sama ? 0.75 : 0.39),
                        'label' => $label,
                    ];
                })->values()->all();

                return Http::response(['model_versi' => 'if-uji-2026.12.08', 'minggu_mulai' => $r['minggu_mulai'], 'eps' => 0.001, 'ambang' => 0.614, 'min_presensi' => $r['min_presensi'], 'hasil' => $hasil]);
            },
            'ml.test/health' => fn () => $this->mlMati ? Http::failedConnection() : Http::response(['status' => 'ok', 'model_siap' => true, 'model_versi' => 'if-uji-2026.12.08']),
        ]);
    }
}
