<?php

namespace App\Services\MasterData\Data;

/**
 * Akun dari POST /auth/login Master Data (UserResource dengan relasi unit, karyawan, siswa, orang tua).
 * Master Data membuat akun ini otomatis untuk setiap siswa, karyawan, dan orang tua; akun
 * superadmin/operator adalah akun backoffice Master Data. Hanya akun dengan karyawan_id yang boleh
 * memakai aplikasi ini (PLAN 4.1).
 *
 * karyawan_id terisi tetapi `karyawan` null berarti pegawainya sudah dihapus di Master Data.
 */
final readonly class PenggunaMaster
{
    public function __construct(
        public int $id,
        public string $nama,
        public ?string $username,
        public string $email,
        /** superadmin, operator, siswa, orang_tua, atau peran utama pegawai */
        public string $role,
        public bool $aktif,
        public ?UnitMaster $unit,
        public ?int $karyawanId,
        public ?KaryawanMaster $karyawan,
        public ?int $siswaId,
        public ?int $orangTuaId,
    ) {}

    /** @param array<mixed> $data */
    public static function dariApi(array $data): self
    {
        $unit = UnitMaster::dariObjek(Baca::objek($data, 'unit'));
        $karyawan = Baca::objek($data, 'karyawan');
        $karyawanMaster = $karyawan === null ? null : KaryawanMaster::dariApi($karyawan, $unit);

        return new self(
            id: Baca::angkaWajib($data, 'id', 'pengguna'),
            nama: Baca::teksWajib($data, 'name', 'pengguna'),
            username: Baca::teks($data, 'username'),
            email: Baca::teks($data, 'email') ?? '',
            role: strtolower(Baca::teks($data, 'role') ?? ''),
            aktif: Baca::bool($data, 'is_aktif'),
            unit: $unit,
            karyawanId: Baca::angka($data, 'karyawan_id') ?? $karyawanMaster?->id,
            karyawan: $karyawanMaster,
            siswaId: Baca::angka($data, 'siswa_id'),
            orangTuaId: Baca::angka($data, 'orang_tua_id'),
        );
    }

    /** Akun pegawai (guru/karyawan) yang data karyawannya masih ada. */
    public function pegawai(): bool
    {
        return $this->karyawanId !== null && $this->karyawan !== null;
    }

    /** Penjelasan untuk akun yang bukan pegawai (pesan penolakan login, G13). */
    public function jenisBukanPegawai(): string
    {
        return match (true) {
            $this->karyawanId !== null => 'pegawai yang sudah dihapus dari Master Data',
            $this->siswaId !== null => 'siswa',
            $this->orangTuaId !== null => 'orang tua/wali',
            default => 'akun pengelola Master Data',
        };
    }

    /** @return array<string, mixed> */
    public function keApi(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->nama,
            'username' => $this->username,
            'email' => $this->email,
            'role' => $this->role,
            'unit_id' => $this->unit?->id,
            'unit' => $this->unit?->keApi(),
            'is_aktif' => $this->aktif,
            'karyawan_id' => $this->karyawanId,
            'karyawan' => $this->karyawan?->keApi(),
            'siswa_id' => $this->siswaId,
            'orang_tua_id' => $this->orangTuaId,
        ];
    }
}
