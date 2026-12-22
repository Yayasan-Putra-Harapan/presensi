<?php

namespace App\Services\MasterData;

use App\Services\MasterData\Data\BangunanMaster;
use App\Services\MasterData\Data\KaryawanMaster;
use App\Services\MasterData\Data\PenggunaMaster;
use App\Services\MasterData\Data\ProfilMaster;
use App\Services\MasterData\Data\UnitMaster;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Klien REST API Master Data (Laravel Sanctum, prefix /api/v1). Kontrak yang dipakai (PLAN 1.2):
 *
 *   POST auth/login     {login, password, device_name} -> 200 {data: {token, user: UserResource + unit, karyawan}}
 *                       401 kredensial salah, 403 akun non-aktif
 *   POST auth/logout    (Bearer token pengguna)
 *   GET  users/{id}     -> {data: UserResource + unit, karyawan}; 404 = tidak ada (login SSO, PLAN 4.6)
 *   GET  units          ?per_page&page -> {data: [UnitResource], meta}
 *   GET  karyawan       ?include_guru=1&per_page&page -> {data: [KaryawanResource + unit, roles], meta}
 *   GET  karyawan/{id}  -> {data: KaryawanResource}; 404 = dihapus
 *   GET  bangunan       ?per_page&page -> {data: [BangunanResource + unit, area], meta}
 *
 * Daftar GET /users sengaja tidak dipakai: isinya ribuan siswa & orang tua, padahal yang dibutuhkan hanya
 * pegawai. Hanya satu akun (users/{id}) yang diambil, saat seseorang masuk lewat SSO.
 */
final class HttpMasterDataClient implements MasterDataClient
{
    /** Pengaman bila meta.last_page tidak wajar. */
    private const MAKS_HALAMAN = 500;

    public function __construct(
        private readonly string $url,
        private readonly ?string $token,
        private readonly int $timeout = 10,
        private readonly int $perHalaman = 100,
        private readonly string $namaPerangkat = 'presensi',
    ) {}

    public function sumber(): string
    {
        return 'http';
    }

    public function login(string $login, string $password): PenggunaMaster
    {
        try {
            $respons = $this->http()->post('auth/login', [
                'login' => $login,
                'password' => $password,
                'device_name' => $this->namaPerangkat,
            ]);
        } catch (ConnectionException $e) {
            throw MasterDataTidakTersedia::koneksi($this->url, $e);
        }

        if (in_array($respons->status(), [401, 422], true)) {
            throw new KredensialDitolak;
        }

        if ($respons->status() === 403) {
            throw new AkunNonaktif;
        }

        if (! $respons->successful()) {
            throw MasterDataTidakTersedia::status($respons->status(), 'auth/login');
        }

        $user = $respons->json('data.user');
        $token = $respons->json('data.token');

        if (is_string($token) && $token !== '') {
            $this->cabutToken($token);
        }

        if (! is_array($user)) {
            throw MasterDataTidakTersedia::formatTidakSesuai('auth/login tanpa data.user');
        }

        return PenggunaMaster::dariApi($user);
    }

    public function akun(int $id): ?PenggunaMaster
    {
        $data = $this->satu("users/{$id}");

        return $data === null ? null : PenggunaMaster::dariApi($data);
    }

    public function unit(): array
    {
        return array_map(UnitMaster::dariApi(...), $this->semuaHalaman('units'));
    }

    public function karyawan(): array
    {
        return array_map(fn (array $k) => KaryawanMaster::dariApi($k), $this->semuaHalaman('karyawan', ['include_guru' => 1]));
    }

    public function karyawanSatu(int $id): ?KaryawanMaster
    {
        $data = $this->satu("karyawan/{$id}");

        return $data === null ? null : KaryawanMaster::dariApi($data);
    }

    public function profilKaryawan(int $id): ?ProfilMaster
    {
        $data = $this->satu("karyawan/{$id}");

        return $data === null ? null : ProfilMaster::dariKaryawan($data);
    }

    public function bangunan(): array
    {
        return array_map(BangunanMaster::dariApi(...), $this->semuaHalaman('bangunan'));
    }

    /**
     * Data (sudah dipetakan ulang ke bentuk ringkas) untuk ekspor fixture.
     *
     * @return array{units: list<array<string, mixed>>, karyawan: list<array<string, mixed>>, bangunan: list<array<string, mixed>>}
     */
    public function eksporRingkas(): array
    {
        return [
            'units' => array_map(fn (UnitMaster $u) => $u->keApi(), $this->unit()),
            'karyawan' => array_map(fn (KaryawanMaster $k) => $k->keApi(), $this->karyawan()),
            'bangunan' => array_map(fn (BangunanMaster $b) => $b->keApi(), $this->bangunan()),
        ];
    }

    /**
     * Aplikasi ini hanya butuh identitas dari login; token pengguna Master Data tidak disimpan supaya
     * tidak bisa dipakai memanggil API data Master Data. Gagal mencabut tidak menggagalkan login.
     */
    private function cabutToken(string $token): void
    {
        try {
            $this->http()->withToken($token)->post('auth/logout');
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * @param  array<string, int|string>  $query
     * @return list<array<mixed>>
     */
    private function semuaHalaman(string $path, array $query = []): array
    {
        if ($this->token === null || $this->token === '') {
            throw MasterDataTidakTersedia::tanpaToken();
        }

        $hasil = [];
        $halaman = 1;

        do {
            $respons = $this->ambil($path, [...$query, 'per_page' => $this->perHalaman, 'page' => $halaman]);
            $data = $respons->json('data');

            if (! is_array($data)) {
                throw MasterDataTidakTersedia::formatTidakSesuai("{$path} tanpa array data");
            }

            foreach ($data as $baris) {
                if (is_array($baris)) {
                    $hasil[] = $baris;
                }
            }

            $terakhir = $respons->json('meta.last_page');
            $terakhir = is_int($terakhir) ? $terakhir : 1;
            $halaman++;
        } while ($halaman <= $terakhir && $halaman <= self::MAKS_HALAMAN);

        return $hasil;
    }

    /**
     * Satu resource ({data: {...}}); null bila 404.
     *
     * @return array<mixed>|null
     */
    private function satu(string $path): ?array
    {
        if ($this->token === null || $this->token === '') {
            throw MasterDataTidakTersedia::tanpaToken();
        }

        $respons = $this->ambil($path, [], boleh404: true);

        if ($respons->status() === 404) {
            return null;
        }

        $data = $respons->json('data');

        if (! is_array($data)) {
            throw MasterDataTidakTersedia::formatTidakSesuai("{$path} tanpa objek data");
        }

        return $data;
    }

    /**
     * @param  array<string, int|string>  $query
     */
    private function ambil(string $path, array $query, bool $boleh404 = false): Response
    {
        try {
            $respons = $this->http()
                ->withToken((string) $this->token)
                // Ulangi bila koneksi putus; respons 4xx/5xx tidak diulang.
                ->retry(2, 300, fn (Throwable $e) => $e instanceof ConnectionException, throw: false)
                ->get($path, $query);
        } catch (ConnectionException $e) {
            throw MasterDataTidakTersedia::koneksi($this->url, $e);
        }

        if (! $respons->successful() && ! ($boleh404 && $respons->status() === 404)) {
            throw MasterDataTidakTersedia::status($respons->status(), $path);
        }

        return $respons;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl($this->url)
            ->acceptJson()
            ->asJson()
            ->timeout($this->timeout)
            ->connectTimeout(min(5, $this->timeout));
    }
}
