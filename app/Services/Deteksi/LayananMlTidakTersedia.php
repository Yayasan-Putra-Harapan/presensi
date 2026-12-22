<?php

namespace App\Services\Deteksi;

use RuntimeException;
use Throwable;

/** ml-service mati, menolak token, atau membalas dengan bentuk yang tidak sesuai kontrak. */
final class LayananMlTidakTersedia extends RuntimeException
{
    public static function belumDiatur(): self
    {
        return new self('ML_SERVICE_TOKEN belum diisi. Isi dengan token `presensi` dari ML_SERVICE_TOKENS ml-service.');
    }

    public static function koneksi(string $url, Throwable $e): self
    {
        return new self("Layanan ML di {$url} tidak dapat dihubungi. Pastikan ml-service berjalan.", previous: $e);
    }

    public static function status(int $status, string $pesan): self
    {
        return new self(match ($status) {
            401 => 'Token layanan ML ditolak (401). Samakan ML_SERVICE_TOKEN dengan ML_SERVICE_TOKENS di ml-service.',
            503 => 'Model ML belum dilatih (503). Jalankan generate_synthetic.py lalu train.py di ml-service.',
            default => "Layanan ML membalas HTTP {$status}".($pesan !== '' ? ": {$pesan}" : '.'),
        });
    }

    public static function formatTidakSesuai(string $rincian): self
    {
        return new self("Balasan layanan ML tidak sesuai kontrak: {$rincian}.");
    }
}
