<?php

namespace App\Services\MasterData;

use App\Models\User;

/**
 * Detail pegawai yang tidak disalin ke cermin (telepon, email, tempat/tanggal lahir, foto), diambil dari
 * GET /karyawan/{id} setiap kali dibutuhkan dan tidak disimpan (PLAN 1.3). Dikirim ke halaman sebagai
 * Inertia deferred prop. Kegagalan Master Data tidak menggagalkan halaman.
 */
final class ProfilMasterPegawai
{
    public function __construct(private readonly MasterDataClient $master) {}

    /**
     * @return array{status: 'ada'|'lokal'|'tidak_ditemukan'|'gagal', pesan: string|null, data: array<string, mixed>|null}
     */
    public function untuk(User $user): array
    {
        if (! $user->dariMaster()) {
            return ['status' => 'lokal', 'pesan' => null, 'data' => null];
        }

        try {
            $profil = $this->master->profilKaryawan((int) $user->master_karyawan_id);
        } catch (MasterDataTidakTersedia $e) {
            report($e);

            return ['status' => 'gagal', 'pesan' => 'Data dari Master Data tidak bisa dimuat saat ini. Coba lagi nanti.', 'data' => null];
        }

        if ($profil === null) {
            return ['status' => 'tidak_ditemukan', 'pesan' => 'Pegawai ini tidak ditemukan di Master Data.', 'data' => null];
        }

        return ['status' => 'ada', 'pesan' => null, 'data' => $profil->keArray()];
    }
}
