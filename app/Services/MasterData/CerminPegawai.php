<?php

namespace App\Services\MasterData;

use App\Enums\StatusMaster;
use App\Enums\SumberRiwayatUnit;
use App\Models\User;
use App\Services\Kepegawaian\RiwayatUnit;
use App\Services\MasterData\Data\KaryawanMaster;
use Illuminate\Support\Facades\DB;

/**
 * Menulis pegawai Master Data ke tabel cermin `users` + riwayat unit (PLAN 4.2 langkah 3). Dipakai
 * sinkronisasi DAN login, supaya hasilnya selalu sama.
 *
 * Kolom Master Data (nama, nomor induk, unit, peran, kategori, status kepegawaian, tanggal masuk, status
 * aktif) selalu ditimpa. `role` (admin/sdm) dan `wajib_presensi` milik aplikasi ini dan tidak disentuh.
 * Pegawai yang menjadi nonaktif/dihapus otomatis dikeluarkan dari semua perangkat.
 */
final class CerminPegawai
{
    public function __construct(
        private readonly PemetaanPegawai $pemetaan,
        private readonly CerminUnit $unit,
        private readonly RiwayatUnit $riwayat,
    ) {}

    /**
     * @param  int|null  $masterUserId  users.id Master Data (hanya diketahui saat login)
     * @param  bool  $akunAktif  status akun login Master Data (hanya diketahui saat login)
     */
    public function simpan(KaryawanMaster $k, RingkasanSinkron $catat, SumberRiwayatUnit $sumber = SumberRiwayatUnit::Sinkron,
        ?int $masterUserId = null, bool $akunAktif = true): ?User
    {
        $status = $this->pemetaan->status($k, $akunAktif);
        $user = User::query()->where('master_karyawan_id', $k->id)->first();

        if ($user === null && ! $status->aktif()) {
            // Pegawai yang sudah keluar sebelum pernah tercatat di sini tidak perlu disalin.
            $catat->tambah('dilewati');

            return null;
        }

        $baru = $user === null;
        $user ??= new User;
        $aktifSebelumnya = $baru || $user->is_active;

        $user->forceFill($this->pemetaan->atribut($k) + [
            'unit_id' => $this->unit->idLokal($k->unitId, $k->unit),
            'status_master' => $status,
            'is_active' => $status->aktif(),
        ]);
        if ($masterUserId !== null) {
            $user->master_user_id = $masterUserId;
        }
        if ($baru) {
            // Login lewat Master Data; kata sandi tidak disimpan.
            $user->password = null;
        }

        if ($status->aktif() && $user->unit_id === null) {
            $catat->konflik("{$k->nama} (ID karyawan Master Data {$k->id}): unit tidak ditemukan. Jalankan sinkronisasi unit.");
        }

        $berubah = $user->isDirty();
        $user->synced_at = now();

        $kejadian = DB::transaction(function () use ($user, $sumber) {
            $user->save();

            return $this->riwayat->sesuaikan($user, $user->unit_id, $user->kategori, $user->is_active, $sumber);
        });

        if ($kejadian !== null) {
            $catat->tambah("riwayat_{$kejadian}");
        }

        if ($aktifSebelumnya && ! $user->is_active) {
            $this->akhiriAkses($user);
            $catat->tambah('dinonaktifkan');
        } elseif (! $aktifSebelumnya && $user->is_active) {
            $catat->tambah('diaktifkan_kembali');
        }

        $catat->tambah(match (true) {
            $baru => 'dibuat',
            $berubah || $kejadian !== null => 'diperbarui',
            default => 'tetap',
        });

        return $user;
    }

    /** Pegawai yang dipastikan sudah dihapus di Master Data (GET /karyawan/{id} = 404). */
    public function tandaiDihapus(User $user, RingkasanSinkron $catat): void
    {
        $aktifSebelumnya = $user->is_active;

        $user->forceFill([
            'status_master' => StatusMaster::Dihapus,
            'is_active' => false,
            'synced_at' => now(),
        ]);

        $kejadian = DB::transaction(function () use ($user) {
            $user->save();

            return $this->riwayat->sesuaikan($user, $user->unit_id, $user->kategori, false, SumberRiwayatUnit::Sinkron);
        });

        if ($kejadian !== null) {
            $catat->tambah("riwayat_{$kejadian}");
        }
        if ($aktifSebelumnya) {
            $this->akhiriAkses($user);
            $catat->tambah('dinonaktifkan');
        }
        $catat->tambah('dihapus');
    }

    /** Semua token API & sesi web pegawai itu dicabut (PLAN 4.2: nonaktif → sesi login dicabut). */
    private function akhiriAkses(User $user): void
    {
        $user->tokens()->delete();

        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }
}
