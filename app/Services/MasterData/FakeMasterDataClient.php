<?php

namespace App\Services\MasterData;

use App\Services\MasterData\Data\BangunanMaster;
use App\Services\MasterData\Data\KaryawanMaster;
use App\Services\MasterData\Data\PenggunaMaster;
use App\Services\MasterData\Data\ProfilMaster;
use App\Services\MasterData\Data\UnitMaster;
use Illuminate\Support\Str;

/**
 * Master Data tiruan dari file JSON (database/fixtures/master-data), untuk development, demo, dan
 * seeder tanpa server Master Data. Isi file berbentuk sama dengan respons API Master Data
 * ({"data": [...]}), jadi bisa diganti hasil `php artisan master:ekspor-fixture`:
 *
 *   units.json     GET /units
 *   karyawan.json  GET /karyawan?include_guru=1 (+ unit, roles); juga dipakai GET /karyawan/{id}
 *   bangunan.json  GET /bangunan (+ unit, area)
 *   login.json     akun non-pegawai (siswa, orang tua, backoffice) untuk mencoba penolakan login
 *
 * Login pegawai: NIP, NUPTK, atau email karyawan + kata sandi config('master_data.fake_password').
 * users.id akun pegawai tiruan = 1000 + karyawan.id. Tidak boleh dipakai di produksi (AppServiceProvider).
 */
final class FakeMasterDataClient implements MasterDataClient
{
    public const OFFSET_USER_ID = 1000;

    public function __construct(
        private readonly string $folder,
        private readonly string $password,
    ) {}

    public function sumber(): string
    {
        return 'fake';
    }

    public function login(string $login, string $password): PenggunaMaster
    {
        $login = Str::lower(trim($login));
        $akun = $this->akunPegawai($login) ?? $this->akunLain($login);

        if ($akun === null || ! hash_equals($this->password, $password)) {
            throw new KredensialDitolak;
        }

        if (! $akun->aktif) {
            throw new AkunNonaktif;
        }

        return $akun;
    }

    /** users.id pegawai tiruan = 1000 + karyawan.id; akun lain dari login.json. */
    public function akun(int $id): ?PenggunaMaster
    {
        $karyawan = $id > self::OFFSET_USER_ID ? $this->mentahKaryawan($id - self::OFFSET_USER_ID) : null;

        if ($karyawan !== null) {
            return $this->penggunaPegawai(KaryawanMaster::dariApi($karyawan));
        }

        foreach ($this->baca('login.json', wajib: false) as $u) {
            if (($u['id'] ?? null) === $id) {
                return PenggunaMaster::dariApi($u);
            }
        }

        return null;
    }

    public function unit(): array
    {
        return array_map(UnitMaster::dariApi(...), $this->baca('units.json'));
    }

    public function karyawan(): array
    {
        return array_map(fn (array $k) => KaryawanMaster::dariApi($k), $this->baca('karyawan.json'));
    }

    public function karyawanSatu(int $id): ?KaryawanMaster
    {
        $data = $this->mentahKaryawan($id);

        return $data === null ? null : KaryawanMaster::dariApi($data);
    }

    public function profilKaryawan(int $id): ?ProfilMaster
    {
        $data = $this->mentahKaryawan($id);

        return $data === null ? null : ProfilMaster::dariKaryawan($data);
    }

    public function bangunan(): array
    {
        return array_map(BangunanMaster::dariApi(...), $this->baca('bangunan.json'));
    }

    private function akunPegawai(string $login): ?PenggunaMaster
    {
        foreach ($this->baca('karyawan.json') as $k) {
            $cocok = array_filter([$k['nip'] ?? null, $k['nuptk'] ?? null, $k['email'] ?? null], 'is_string');
            if (! in_array($login, array_map(fn (string $s) => Str::lower($s), $cocok), true)) {
                continue;
            }

            return $this->penggunaPegawai(KaryawanMaster::dariApi($k));
        }

        return null;
    }

    private function penggunaPegawai(KaryawanMaster $karyawan): PenggunaMaster
    {
        return new PenggunaMaster(
            id: self::OFFSET_USER_ID + $karyawan->id,
            nama: $karyawan->nama,
            username: $karyawan->nomorInduk(),
            email: $karyawan->email ?? "pegawai{$karyawan->id}@putraharapan.sch.id",
            role: $karyawan->peran,
            aktif: $karyawan->aktif,
            unit: $karyawan->unit,
            karyawanId: $karyawan->id,
            karyawan: $karyawan,
            siswaId: null,
            orangTuaId: null,
        );
    }

    private function akunLain(string $login): ?PenggunaMaster
    {
        foreach ($this->baca('login.json', wajib: false) as $u) {
            $cocok = array_filter([$u['email'] ?? null, $u['username'] ?? null], 'is_string');
            if (in_array($login, array_map(fn (string $s) => Str::lower($s), $cocok), true)) {
                return PenggunaMaster::dariApi($u);
            }
        }

        return null;
    }

    /** @return array<mixed>|null */
    private function mentahKaryawan(int $id): ?array
    {
        foreach ($this->baca('karyawan.json') as $k) {
            if (($k['id'] ?? null) === $id) {
                return $k;
            }
        }

        return null;
    }

    /**
     * @return list<array<mixed>>
     */
    private function baca(string $berkas, bool $wajib = true): array
    {
        $path = rtrim($this->folder, '/\\').DIRECTORY_SEPARATOR.$berkas;

        if (! is_file($path)) {
            if (! $wajib) {
                return [];
            }

            throw new MasterDataTidakTersedia("Fixture Master Data {$berkas} tidak ditemukan di {$this->folder}.");
        }

        $isi = json_decode((string) file_get_contents($path), true);
        $data = is_array($isi) ? ($isi['data'] ?? null) : null;

        if (! is_array($data)) {
            throw MasterDataTidakTersedia::formatTidakSesuai("{$berkas} harus berbentuk {\"data\": [...]}");
        }

        return array_values(array_filter($data, 'is_array'));
    }
}
