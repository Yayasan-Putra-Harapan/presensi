<?php

namespace App\Services\MasterData;

use App\Enums\StatusSinkronisasi;
use App\Models\RiwayatSinkronisasi;
use App\Models\User;

/**
 * Isi database harus berasal dari satu sumber Master Data saja. Fixture (MDM_DRIVER=fake) memakai ID
 * 1, 2, 3, ... yang bisa sama dengan ID pegawai di server Master Data sungguhan. Bila database demo
 * disinkronkan ke server sungguhan (atau sebaliknya), nama & NIP orang asli akan ditempelkan ke riwayat
 * presensi, izin, dan cuti demo milik pegawai fixture ber-ID sama.
 *
 * Sumber isi database = sumber sinkronisasi sukses terakhir. Database tanpa pegawai dari Master Data
 * belum punya sumber, jadi boleh diisi dari mana saja.
 */
final class PenjagaSumber
{
    public function __construct(private readonly MasterDataClient $client) {}

    /** Pesan penolakan bila sumber isi database berbeda dengan MDM_DRIVER saat ini; null bila cocok. */
    public function bentrok(): ?string
    {
        $lama = $this->sumberIsi();
        $kini = $this->client->sumber();

        if ($lama === null || $lama === $kini) {
            return null;
        }

        return $lama === 'fake'
            ? 'Database ini berisi data demo dari fixture Master Data, sedangkan aplikasi kini tersambung ke server Master Data '
                .'sungguhan. ID pegawai fixture bisa sama dengan ID pegawai asli, jadi keduanya tidak boleh dicampur. '
                .'Kosongkan database dulu: php artisan migrate:fresh --seed.'
            : 'Database ini berisi data dari server Master Data sungguhan, sedangkan MDM_DRIVER=fake (fixture). Fixture tidak '
                .'boleh menimpa data asli. Kembalikan MDM_DRIVER=http atau pakai database lain untuk demo.';
    }

    /** fake / http, atau null bila database belum berisi pegawai dari Master Data. */
    public function sumberIsi(): ?string
    {
        if (! User::query()->pegawai()->exists()) {
            return null;
        }

        $sumber = RiwayatSinkronisasi::query()
            ->where('status', StatusSinkronisasi::Sukses)
            ->orderByDesc('selesai_at')
            ->orderByDesc('id')
            ->value('sumber');

        return is_string($sumber) ? $sumber : null;
    }
}
