<?php

namespace Tests\Concerns;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Tiruan API Master Data lewat Http::fake (base URL test: https://mdm.test/api/v1, lihat phpunit.xml),
 * sehingga HttpMasterDataClient ikut teruji (kontrak). Isi awal = fixture database/fixtures/master-data;
 * test boleh mengubahnya (mutasi, nonaktif, dihapus, area berubah) sebelum sinkronisasi berikutnya.
 *
 *   GET units, karyawan?include_guru=1, bangunan (berpaginasi), karyawan/{id} (404 bila dihapus)
 *   GET users/{id} (login SSO): pegawai = 1000 + karyawan.id, akun lain dari login.json, selain itu 404
 *   POST auth/login (kata sandi `password`), auth/logout
 */
trait TiruMasterData
{
    /** @var list<array<string, mixed>> */
    protected array $unitTiruan = [];

    /** @var list<array<string, mixed>> */
    protected array $karyawanTiruan = [];

    /** @var list<array<string, mixed>> */
    protected array $bangunanTiruan = [];

    /** @var list<array<string, mixed>> akun non-pegawai (login.json) */
    protected array $akunLainTiruan = [];

    /** @var list<int> karyawan yang tidak muncul di daftar tetapi masih ada (GET /karyawan/{id} = 200) */
    protected array $karyawanTersembunyi = [];

    protected bool $masterMati = false;

    protected function tiruMasterDariFixture(): void
    {
        $baca = fn (string $berkas) => json_decode((string) file_get_contents(database_path("fixtures/master-data/{$berkas}")), true)['data'];
        $this->unitTiruan = $baca('units.json');
        $this->karyawanTiruan = $baca('karyawan.json');
        $this->bangunanTiruan = $baca('bangunan.json');
        $this->akunLainTiruan = $baca('login.json');

        Http::fake([
            'mdm.test/api/v1/units*' => fn (Request $r) => $this->masterMati ? Http::failedConnection() : $this->halaman($this->unitTiruan, $r),
            'mdm.test/api/v1/karyawan/*' => fn (Request $r) => $this->masterMati ? Http::failedConnection() : $this->karyawanSatu($r),
            'mdm.test/api/v1/karyawan*' => fn (Request $r) => $this->masterMati ? Http::failedConnection() : $this->halaman(
                array_values(array_filter($this->karyawanTiruan, fn (array $k) => ! in_array($k['id'], $this->karyawanTersembunyi, true))),
                $r,
            ),
            'mdm.test/api/v1/bangunan*' => fn (Request $r) => $this->masterMati ? Http::failedConnection() : $this->halaman($this->bangunanTiruan, $r),
            'mdm.test/api/v1/users/*' => fn (Request $r) => $this->masterMati ? Http::failedConnection() : $this->akunSatu($r),
            'mdm.test/api/v1/auth/login' => fn (Request $r) => $this->masterMati ? Http::failedConnection() : $this->login($r),
            'mdm.test/api/v1/auth/logout' => Http::response(['status' => 'success', 'message' => 'Berhasil logout.']),
        ]);
    }

    /** @param  array<string, mixed>  $ubah */
    protected function ubahKaryawanMaster(int $id, array $ubah): void
    {
        foreach ($this->karyawanTiruan as $i => $k) {
            if ($k['id'] === $id) {
                if (isset($ubah['unit_id'])) {
                    $unit = collect($this->unitTiruan)->firstWhere('id', $ubah['unit_id']);
                    $ubah['unit'] = ['id' => $unit['id'], 'kode_unit' => $unit['kode_unit'], 'nama_unit' => $unit['nama_unit'], 'jenjang' => $unit['jenjang']];
                }
                $this->karyawanTiruan[$i] = array_replace($k, $ubah);
            }
        }
    }

    protected function hapusKaryawanMaster(int $id): void
    {
        $this->karyawanTiruan = array_values(array_filter($this->karyawanTiruan, fn (array $k) => $k['id'] !== $id));
    }

    /** @param  array<string, mixed>|null  $area  GeoJSON Polygon */
    protected function ubahAreaBangunan(string $kode, ?array $area): void
    {
        foreach ($this->bangunanTiruan as $i => $b) {
            if ($b['kode_bangunan'] === $kode) {
                $this->bangunanTiruan[$i]['area'] = $area;
            }
        }
    }

    /**
     * Persegi seperti dikirim Master Data: GeoJSON Polygon, posisi [lng, lat], ring tertutup.
     *
     * @return array{type: string, coordinates: list<list<array{0: float, 1: float}>>}
     */
    protected function areaGeoJson(float $lat, float $lng, float $setengahSisi = 0.0002): array
    {
        $ring = [
            [$lng - $setengahSisi, $lat - $setengahSisi],
            [$lng + $setengahSisi, $lat - $setengahSisi],
            [$lng + $setengahSisi, $lat + $setengahSisi],
            [$lng - $setengahSisi, $lat + $setengahSisi],
        ];
        $ring[] = $ring[0];

        return ['type' => 'Polygon', 'coordinates' => [$ring]];
    }

    private function karyawanSatu(Request $r): PromiseInterface
    {
        $id = (int) basename((string) parse_url($r->url(), PHP_URL_PATH));
        $k = collect($this->karyawanTiruan)->firstWhere('id', $id);

        return $k === null
            ? Http::response(['message' => 'Data tidak ditemukan.'], 404)
            : Http::response(['data' => $k]);
    }

    private function login(Request $r): PromiseInterface
    {
        $login = strtolower((string) $r['login']);
        if ($r['password'] !== 'password') {
            return Http::response(['status' => 'error', 'message' => 'Kredensial yang diberikan tidak cocok dengan data kami.'], 401);
        }

        $user = null;
        foreach ($this->karyawanTiruan as $k) {
            if (in_array($login, array_map('strtolower', array_filter([$k['nip'], $k['nuptk'], $k['email']], 'is_string')), true)) {
                $user = $this->akunPegawai($k);
            }
        }
        foreach ($this->akunLainTiruan as $a) {
            if (in_array($login, array_map('strtolower', array_filter([$a['email'], $a['username']], 'is_string')), true)) {
                $user = $a;
            }
        }

        if ($user === null) {
            return Http::response(['status' => 'error', 'message' => 'Kredensial yang diberikan tidak cocok dengan data kami.'], 401);
        }
        if (! $user['is_aktif']) {
            return Http::response(['status' => 'error', 'message' => 'Akun pengguna ini berstatus non-aktif.'], 403);
        }

        return Http::response(['status' => 'success', 'data' => ['token' => 'token-pengguna-uji', 'token_type' => 'Bearer', 'user' => $user]]);
    }

    /** GET users/{id}: UserResource yang sama dengan respons login. */
    private function akunSatu(Request $r): PromiseInterface
    {
        $id = (int) basename((string) parse_url($r->url(), PHP_URL_PATH));
        $k = collect($this->karyawanTiruan)->firstWhere('id', $id - 1000);
        $user = $k !== null ? $this->akunPegawai($k) : collect($this->akunLainTiruan)->firstWhere('id', $id);

        return $user === null
            ? Http::response(['message' => 'Data tidak ditemukan.'], 404)
            : Http::response(['data' => $user]);
    }

    /**
     * Akun MDM seorang pegawai (users.id = 1000 + karyawan.id): unit di user, karyawan tanpa unit.
     *
     * @param  array<string, mixed>  $k
     * @return array<string, mixed>
     */
    private function akunPegawai(array $k): array
    {
        return [
            'id' => 1000 + $k['id'], 'name' => $k['nama'], 'username' => $k['nip'] ?? $k['nuptk'], 'email' => $k['email'],
            'role' => $k['role'], 'is_aktif' => $k['is_aktif'], 'unit_id' => $k['unit_id'], 'unit' => $k['unit'],
            'karyawan_id' => $k['id'], 'karyawan' => array_diff_key($k, ['unit' => true]), 'siswa_id' => null, 'orang_tua_id' => null,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $baris
     */
    private function halaman(array $baris, Request $r): PromiseInterface
    {
        parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $query);
        $perHalaman = max(1, (int) ($query['per_page'] ?? 15));
        $halaman = max(1, (int) ($query['page'] ?? 1));

        return Http::response([
            'data' => array_slice($baris, ($halaman - 1) * $perHalaman, $perHalaman),
            'meta' => [
                'current_page' => $halaman,
                'last_page' => max(1, (int) ceil(count($baris) / $perHalaman)),
                'per_page' => $perHalaman,
                'total' => count($baris),
            ],
        ]);
    }
}
