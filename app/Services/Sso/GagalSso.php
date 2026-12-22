<?php

namespace App\Services\Sso;

use RuntimeException;
use Throwable;

/**
 * Login lewat SSO tidak bisa diselesaikan: portal SSO tidak dapat dihubungi, menolak penukaran kode,
 * atau id_token tidak sah. Pesannya untuk log (tanpa token/secret); pengguna melihat pesan umum.
 */
final class GagalSso extends RuntimeException
{
    public static function koneksi(string $url, ?Throwable $sebab = null): self
    {
        return new self("Portal SSO ({$url}) tidak dapat dihubungi.", 0, $sebab);
    }

    public static function status(int $status, string $endpoint, mixed $galat = null): self
    {
        $keterangan = is_string($galat) && $galat !== '' ? " ({$galat})" : '';

        return new self("Portal SSO mengembalikan {$status}{$keterangan} saat memanggil {$endpoint}.");
    }

    public static function token(string $alasan, ?Throwable $sebab = null): self
    {
        return new self("id_token SSO ditolak: {$alasan}.", 0, $sebab);
    }
}
