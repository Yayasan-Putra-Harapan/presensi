<?php

namespace App\Services\MasterData\Data;

/**
 * Detail satu pegawai dari GET /karyawan/{id} Master Data untuk DITAMPILKAN saja (PLAN 1.3). Tidak
 * pernah disimpan. NIK, alamat, dan pendidikan sengaja tidak dibaca.
 */
final readonly class ProfilMaster
{
    /**
     * @param  list<string>  $peran  label peran Master Data, mis. ["Guru", "Kepala Sekolah"]
     */
    public function __construct(
        public ?string $unit,
        public ?string $nip,
        public ?string $nuptk,
        public ?string $noHp,
        public ?string $email,
        public ?string $jenisKelamin,
        public ?string $tempatLahir,
        public ?string $tanggalLahir,
        public ?string $statusKepegawaian,
        public ?string $tanggalMasuk,
        public ?string $fotoUrl,
        public array $peran = [],
    ) {}

    /** @param array<mixed> $data KaryawanResource (+ unit, roles) */
    public static function dariKaryawan(array $data): self
    {
        $unit = Baca::objek($data, 'unit');

        return new self(
            unit: $unit === null ? null : Baca::teks($unit, 'nama_unit'),
            nip: Baca::teks($data, 'nip'),
            nuptk: Baca::teks($data, 'nuptk'),
            noHp: Baca::teks($data, 'telepon'),
            email: Baca::teks($data, 'email'),
            jenisKelamin: Baca::jenisKelamin(Baca::teks($data, 'jenis_kelamin')),
            tempatLahir: Baca::teks($data, 'tempat_lahir'),
            tanggalLahir: Baca::teks($data, 'tanggal_lahir'),
            statusKepegawaian: Baca::teks($data, 'status_kepegawaian'),
            tanggalMasuk: Baca::teks($data, 'tanggal_masuk'),
            fotoUrl: Baca::teks($data, 'foto_url'),
            peran: array_map(
                fn (string $r) => ucwords(str_replace('_', ' ', $r)),
                KaryawanMaster::daftarPeran($data['roles'] ?? null, strtolower(Baca::teks($data, 'role') ?? '')),
            ),
        );
    }

    /** @return array<string, mixed> */
    public function keArray(): array
    {
        return [
            'unit' => $this->unit,
            'nip' => $this->nip,
            'nuptk' => $this->nuptk,
            'no_hp' => $this->noHp,
            'email' => $this->email,
            'jenis_kelamin' => $this->jenisKelamin,
            'tempat_lahir' => $this->tempatLahir,
            'tanggal_lahir' => $this->tanggalLahir,
            'status_kepegawaian' => $this->statusKepegawaian,
            'tanggal_masuk' => $this->tanggalMasuk,
            'foto_url' => $this->fotoUrl,
            'peran' => $this->peran,
        ];
    }
}
