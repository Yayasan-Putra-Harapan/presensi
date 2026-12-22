<?php

namespace App\Services\MasterData\Data;

/**
 * Bagian KaryawanResource Master Data yang dibutuhkan Presensi (GET /karyawan?include_guru=1,
 * GET /karyawan/{id}, dan objek `karyawan` di respons login). NIK, alamat, kontak, dan tanggal lahir
 * tidak dibaca (diambil lewat ProfilMasterPegawai saat ditampilkan).
 *
 * Guru dan karyawan satu tabel di Master Data. Satu pegawai bisa punya beberapa peran (`roles`, mis.
 * ["guru", "kepala_sekolah"]); `role` adalah peran utamanya. Respons tanpa `roles` dibaca sebagai [role].
 */
final readonly class KaryawanMaster
{
    /**
     * @param  list<string>  $peranDaftar  guru, pustakawan, musyrif, ketua_yayasan, kepala_sekolah, staf
     */
    public function __construct(
        public int $id,
        public ?string $nip,
        public ?string $nuptk,
        public string $nama,
        /** Peran utama. */
        public string $peran,
        public array $peranDaftar,
        public ?int $unitId,
        public ?UnitMaster $unit,
        public ?string $statusKepegawaian,
        /** Y-m-d */
        public ?string $tanggalMasuk,
        public bool $aktif,
        public ?string $email = null,
    ) {}

    /**
     * @param  array<mixed>  $data
     * @param  UnitMaster|null  $unitCadangan  dipakai bila `unit` tidak ikut dikirim (respons login hanya
     *                                         memuat user.unit, bukan karyawan.unit)
     */
    public static function dariApi(array $data, ?UnitMaster $unitCadangan = null): self
    {
        $peran = strtolower(Baca::teks($data, 'role') ?? '');
        $unit = UnitMaster::dariObjek(Baca::objek($data, 'unit'));
        $unitId = Baca::angka($data, 'unit_id') ?? $unit->id ?? $unitCadangan?->id;
        $unit ??= $unitCadangan !== null && $unitCadangan->id === $unitId ? $unitCadangan : null;
        $tanggalMasuk = Baca::teks($data, 'tanggal_masuk');

        return new self(
            id: Baca::angkaWajib($data, 'id', 'karyawan'),
            nip: Baca::teks($data, 'nip'),
            nuptk: Baca::teks($data, 'nuptk'),
            nama: Baca::teksWajib($data, 'nama', 'karyawan'),
            peran: $peran,
            peranDaftar: self::daftarPeran($data['roles'] ?? null, $peran),
            unitId: $unitId,
            unit: $unit,
            statusKepegawaian: ($s = Baca::teks($data, 'status_kepegawaian')) === null ? null : strtolower($s),
            tanggalMasuk: $tanggalMasuk !== null && preg_match('/^\d{4}-\d{2}-\d{2}/', $tanggalMasuk) === 1 ? substr($tanggalMasuk, 0, 10) : null,
            aktif: Baca::bool($data, 'is_aktif', true),
            email: Baca::teks($data, 'email'),
        );
    }

    /** NIP, lalu NUPTK. NIK tidak dipakai karena data kependudukan. */
    public function nomorInduk(): ?string
    {
        return $this->nip ?? $this->nuptk;
    }

    /** @return array<string, mixed> */
    public function keApi(): array
    {
        return [
            'id' => $this->id,
            'nip' => $this->nip,
            'nuptk' => $this->nuptk,
            'nama' => $this->nama,
            'unit_id' => $this->unitId,
            'unit' => $this->unit?->keApi(),
            'role' => $this->peran,
            'roles' => $this->peranDaftar,
            'status_kepegawaian' => $this->statusKepegawaian,
            'email' => $this->email,
            'tanggal_masuk' => $this->tanggalMasuk,
            'is_aktif' => $this->aktif,
        ];
    }

    /**
     * `roles` dari API (daftar teks); kosong/tidak ada = [peran utama]. Peran utama selalu ikut.
     *
     * @return list<string>
     */
    public static function daftarPeran(mixed $roles, string $utama): array
    {
        $daftar = [];

        foreach (is_array($roles) ? $roles : [] as $r) {
            if (is_string($r) && trim($r) !== '') {
                $daftar[] = strtolower(trim($r));
            }
        }

        if ($utama !== '') {
            array_unshift($daftar, $utama);
        }

        return array_values(array_unique($daftar));
    }
}
