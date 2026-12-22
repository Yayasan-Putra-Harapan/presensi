<?php

namespace App\Services\MasterData;

use RuntimeException;
use Throwable;

/**
 * Master Data tidak bisa dipakai: server mati/lambat, token layanan ditolak, atau respons
 * tidak sesuai kontrak. Pesannya aman ditampilkan ke admin (tanpa token/kata sandi).
 */
class MasterDataTidakTersedia extends RuntimeException
{
    public static function koneksi(string $url, ?Throwable $sebab = null): self
    {
        return new self("Server Master Data ({$url}) tidak dapat dihubungi.", 0, $sebab);
    }

    public static function tanpaToken(): self
    {
        return new self('MDM_API_TOKEN belum diisi. Minta token khusus Presensi Pegawai ke admin Master Data (menu API Tokens).');
    }

    public static function status(int $status, string $endpoint): self
    {
        return new self(match ($status) {
            401 => "Token Master Data ditolak (401) saat memanggil {$endpoint}. Periksa MDM_API_TOKEN.",
            403 => "Token Master Data tidak berhak memanggil {$endpoint} (403).",
            404 => "Endpoint {$endpoint} tidak ditemukan di Master Data (404). Periksa MDM_API_BASE_URL.",
            429 => "Master Data menolak karena terlalu banyak permintaan (429) saat memanggil {$endpoint}.",
            default => "Master Data mengembalikan kesalahan {$status} saat memanggil {$endpoint}.",
        });
    }

    public static function formatTidakSesuai(string $keterangan): self
    {
        return new self("Respons Master Data tidak sesuai kontrak: {$keterangan}.");
    }
}
