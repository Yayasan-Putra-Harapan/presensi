<?php

namespace App\Services\Kepegawaian;

use App\Enums\Role;
use App\Exceptions\AksiDitolak;
use App\Models\RiwayatUnitPegawai;
use App\Models\User;
use App\Support\Hasil;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

/**
 * Master → Pengguna (PLAN 3.1, 7.1). Pegawai berasal dari Master Data dan tidak dibuat/diubah identitasnya
 * di sini; admin hanya mengatur hak `sdm`, `wajib_presensi`, dan tanggal riwayat unit. Akun lokal hanya
 * untuk admin IT yayasan.
 */
final class LayananPengguna
{
    public function __construct(private readonly RiwayatUnit $riwayat) {}

    /**
     * @param  array<string, mixed>  $filter  q, unit, role, status, sumber, wajib
     * @return LengthAwarePaginator<int, User>
     */
    public function daftar(array $filter): LengthAwarePaginator
    {
        $q = User::query()->with('unit:id,kode,nama');

        if (is_string($filter['q'] ?? null)) {
            $q->cari($filter['q']);
        }
        if (is_numeric($filter['unit'] ?? null)) {
            $q->where('unit_id', (int) $filter['unit']);
        }
        match ($filter['role'] ?? null) {
            'admin' => $q->where('role', Role::Admin->value),
            'sdm' => $q->where('role', Role::Sdm->value),
            'pegawai' => $q->whereNull('role'),
            default => null,
        };
        match ($filter['status'] ?? null) {
            'aktif' => $q->where('is_active', true),
            'nonaktif' => $q->where('is_active', false),
            default => null,
        };
        match ($filter['sumber'] ?? null) {
            'master' => $q->whereNotNull('master_karyawan_id'),
            'lokal' => $q->whereNull('master_karyawan_id'),
            default => null,
        };
        match ($filter['wajib'] ?? null) {
            'ya' => $q->where('wajib_presensi', true),
            'tidak' => $q->where('wajib_presensi', false),
            default => null,
        };

        return $q->orderByDesc('is_active')->orderBy('name')->paginate(25)->withQueryString();
    }

    /**
     * Akun admin lokal (IT yayasan).
     *
     * @param  array<string, mixed>  $data
     * @return Hasil<User>
     */
    public function simpanLokal(array $data): Hasil
    {
        $user = new User;
        $user->forceFill([
            'name' => trim((string) $data['name']),
            'email' => Str::lower(trim((string) $data['email'])),
            'password' => (string) $data['password'],
            'role' => Role::Admin,
            'wajib_presensi' => false,
            'is_active' => (bool) ($data['is_active'] ?? true),
        ])->save();

        return new Hasil("Akun admin {$user->name} dibuat.", $user);
    }

    /**
     * Pegawai Master Data: hak `sdm` & `wajib_presensi`. Akun lokal: nama, email, status, kata sandi.
     *
     * @param  array<string, mixed>  $data  hasil PenggunaRequest
     * @return Hasil<User>
     */
    public function perbarui(User $pengguna, User $petugas, array $data): Hasil
    {
        if ($pengguna->dariMaster()) {
            $pengguna->forceFill([
                'role' => ($data['role'] ?? null) === Role::Sdm->value ? Role::Sdm : null,
                'wajib_presensi' => (bool) $data['wajib_presensi'],
            ])->save();

            return new Hasil("Hak akses {$pengguna->name} diperbarui.", $pengguna);
        }

        $aktif = (bool) $data['is_active'];
        if ($pengguna->id === $petugas->id && ! $aktif) {
            throw new AksiDitolak('Anda tidak bisa menonaktifkan akun Anda sendiri.');
        }
        if (! $aktif) {
            $this->pastikanMasihAdaAdmin($pengguna);
        }

        $nilai = [
            'name' => trim((string) $data['name']),
            'email' => Str::lower(trim((string) $data['email'])),
            'is_active' => $aktif,
        ];
        if (is_string($data['password'] ?? null) && $data['password'] !== '') {
            $nilai['password'] = $data['password'];
        }
        $pengguna->forceFill($nilai)->save();

        return new Hasil("Akun {$pengguna->name} diperbarui.", $pengguna);
    }

    /** @return Hasil<null> */
    public function hapus(User $pengguna, User $petugas): Hasil
    {
        if ($pengguna->dariMaster()) {
            throw new AksiDitolak('Pegawai berasal dari Master Data. Nonaktifkan atau hapus di Master Data, lalu jalankan sinkronisasi.');
        }
        if ($pengguna->id === $petugas->id) {
            throw new AksiDitolak('Anda tidak bisa menghapus akun Anda sendiri.');
        }
        if ($pengguna->punyaRiwayat()) {
            throw new AksiDitolak("{$pengguna->name} sudah punya catatan di aplikasi ini. Nonaktifkan saja.");
        }
        $this->pastikanMasihAdaAdmin($pengguna);

        $pengguna->tokens()->delete();
        $pengguna->delete();

        return new Hasil("Akun {$pengguna->name} dihapus.");
    }

    /**
     * Riwayat unit seorang pegawai (untuk dialog di halaman Pengguna).
     *
     * @return list<array<string, mixed>>
     */
    public function riwayatUnit(User $pengguna): array
    {
        return array_values($this->riwayat->daftar($pengguna)->map(fn (RiwayatUnitPegawai $r) => [
            'id' => $r->id,
            'unit' => $r->unit->kode,
            'unit_nama' => $r->unit->nama,
            'kategori' => $r->kategori->value,
            'kategori_label' => $r->kategori->label(),
            'mulai' => $r->mulai->format('Y-m-d'),
            'selesai' => $r->selesai?->format('Y-m-d'),
            'sumber' => $r->sumber->value,
            'sumber_label' => $r->sumber->label(),
            'keterangan' => $r->keterangan,
        ])->all());
    }

    /**
     * @param  array<string, mixed>  $data  hasil RiwayatUnitRequest
     * @return Hasil<RiwayatUnitPegawai>
     */
    public function ubahRiwayatUnit(User $pengguna, RiwayatUnitPegawai $riwayat, array $data): Hasil
    {
        if ($riwayat->user_id !== $pengguna->id) {
            abort(404);
        }

        $selesai = $data['selesai'] ?? null;
        $keterangan = $data['keterangan'] ?? null;

        return $this->riwayat->ubahTanggal(
            $riwayat,
            (string) $data['mulai'],
            is_string($selesai) && $selesai !== '' ? $selesai : null,
            is_string($keterangan) && trim($keterangan) !== '' ? trim($keterangan) : null,
        );
    }

    private function pastikanMasihAdaAdmin(User $pengguna): void
    {
        if (! $pengguna->punyaRole(Role::Admin)) {
            return;
        }

        $adminLain = User::query()->where('role', Role::Admin->value)->where('is_active', true)->whereKeyNot($pengguna->id)->exists();
        if (! $adminLain) {
            throw new AksiDitolak('Harus ada setidaknya satu admin aktif.');
        }
    }
}
