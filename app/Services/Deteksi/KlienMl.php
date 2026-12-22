<?php

namespace App\Services\Deteksi;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Klien ml-service (FastAPI). Kontrak POST /v1/deteksi (PLAN SiBoard 4.7):
 *
 *   {minggu_mulai, min_presensi, presensi: [{user_id, waktu, latitude, longitude, gedung_id}]}
 *   -> {model_versi, minggu_mulai, eps, ambang, min_presensi,
 *       hasil: [{user_id, jumlah_presensi, var_lat, var_lon, f_lat, f_lon, simpangan_m, skor, label}]}
 *
 * Laravel yang menentukan batas minggu (waktu lokal); ml-service tidak menghitung ulang dari `waktu`.
 */
final class KlienMl
{
    private const LABEL = ['normal', 'anomali', 'data_kurang'];

    /**
     * @param  list<array{user_id: int, waktu: string, latitude: float, longitude: float, gedung_id: int|null}>  $presensi
     * @return array{model_versi: string, eps: float, ambang: float, hasil: list<array{user_id: int, jumlah_presensi: int, var_lat: float, var_lon: float, f_lat: float, f_lon: float, simpangan_m: float|null, skor: float|null, label: string}>}
     */
    public function deteksi(CarbonImmutable $senin, int $minPresensi, array $presensi): array
    {
        try {
            $respons = $this->http()
                ->retry(3, 2000, fn (\Throwable $e) => $e instanceof ConnectionException, throw: false)
                ->post('v1/deteksi', [
                    'minggu_mulai' => $senin->format('Y-m-d'),
                    'min_presensi' => $minPresensi,
                    'presensi' => $presensi,
                ]);
        } catch (ConnectionException $e) {
            throw LayananMlTidakTersedia::koneksi($this->url(), $e);
        }

        if (! $respons->successful()) {
            $detail = $respons->json('detail');
            throw LayananMlTidakTersedia::status($respons->status(), is_string($detail) ? $detail : '');
        }

        return $this->periksa($respons->json());
    }

    /**
     * GET /health, untuk status di halaman. Null bila layanan tidak dapat dihubungi.
     *
     * @return array{model_siap: bool, model_versi: string|null}|null
     */
    public function kesehatan(): ?array
    {
        try {
            $respons = Http::baseUrl($this->url())->acceptJson()->timeout(3)->get('health');
        } catch (ConnectionException|RequestException) {
            return null;
        }
        if (! $respons->successful()) {
            return null;
        }

        $versi = $respons->json('model_versi');

        return ['model_siap' => $respons->json('model_siap') === true, 'model_versi' => is_string($versi) ? $versi : null];
    }

    public function url(): string
    {
        return (string) config('integrasi.ml_service.url');
    }

    private function http(): PendingRequest
    {
        $token = config('integrasi.ml_service.token');
        if (! is_string($token) || $token === '') {
            throw LayananMlTidakTersedia::belumDiatur();
        }

        return Http::baseUrl($this->url().'/')
            ->withToken($token)
            ->acceptJson()
            ->timeout((int) config('integrasi.ml_service.timeout', 60));
    }

    /**
     * @return array{model_versi: string, eps: float, ambang: float, hasil: list<array{user_id: int, jumlah_presensi: int, var_lat: float, var_lon: float, f_lat: float, f_lon: float, simpangan_m: float|null, skor: float|null, label: string}>}
     */
    private function periksa(mixed $body): array
    {
        if (! is_array($body) || ! is_string($body['model_versi'] ?? null) || ! is_numeric($body['ambang'] ?? null) || ! is_array($body['hasil'] ?? null)) {
            throw LayananMlTidakTersedia::formatTidakSesuai('model_versi, ambang, atau hasil tidak ada');
        }

        $hasil = [];
        foreach ($body['hasil'] as $h) {
            if (! is_array($h) || ! is_int($h['user_id'] ?? null) || ! in_array($h['label'] ?? null, self::LABEL, true)) {
                throw LayananMlTidakTersedia::formatTidakSesuai('baris hasil tanpa user_id atau label');
            }
            foreach (['var_lat', 'var_lon', 'f_lat', 'f_lon'] as $k) {
                if (! is_numeric($h[$k] ?? null)) {
                    throw LayananMlTidakTersedia::formatTidakSesuai("{$k} bukan angka");
                }
            }
            $hasil[] = [
                'user_id' => $h['user_id'],
                'jumlah_presensi' => (int) ($h['jumlah_presensi'] ?? 0),
                'var_lat' => (float) $h['var_lat'],
                'var_lon' => (float) $h['var_lon'],
                'f_lat' => (float) $h['f_lat'],
                'f_lon' => (float) $h['f_lon'],
                'simpangan_m' => is_numeric($h['simpangan_m'] ?? null) ? (float) $h['simpangan_m'] : null,
                'skor' => is_numeric($h['skor'] ?? null) ? (float) $h['skor'] : null,
                'label' => (string) $h['label'],
            ];
        }

        return [
            'model_versi' => $body['model_versi'],
            'eps' => (float) ($body['eps'] ?? 0),
            'ambang' => (float) $body['ambang'],
            'hasil' => $hasil,
        ];
    }
}
