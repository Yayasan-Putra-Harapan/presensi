<?php

namespace App\Services\Sso;

/**
 * Isi id_token SSO yang sudah diverifikasi (tanda tangan, iss, aud, exp, nonce).
 *
 * Hanya `sub` yang dipakai untuk menentukan akun; nama dan status hanya pelengkap karena data akun
 * selalu diambil ulang dari Master Data.
 */
final readonly class KlaimSso
{
    public function __construct(
        /** `sub` = users.id Master Data (sama dengan users.master_user_id di cermin). */
        public int $masterUserId,
        public ?string $nama = null,
        /** Klaim `is_aktif` (scope mdm); null bila tidak dikirim. */
        public ?bool $aktif = null,
    ) {}
}
