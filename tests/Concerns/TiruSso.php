<?php

namespace Tests\Concerns;

use App\Http\Controllers\Web\SsoController;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Tiruan portal SSO (https://sso.test): POST /oauth/token dan GET /.well-known/jwks.json.
 *
 * id_token ditandatangani sungguhan (RS256) dengan kunci RSA yang dibuat saat test berjalan, jadi
 * verifikasi tanda tangan di KlienSso ikut teruji. Seperti SSO sungguhan, token tanpa header `kid`.
 */
trait TiruSso
{
    /** @var array<string, array{pribadi: string, jwk: array<string, string>}> */
    private static array $kunciRsaUji = [];

    protected function aktifkanSso(): void
    {
        config([
            'sso.url' => 'https://sso.test',
            'sso.url_internal' => 'https://sso.test',
            'sso.client_id' => 'client-uji',
            'sso.client_secret' => 'rahasia-client-uji',
            'sso.redirect' => 'https://aplikasi.test/auth/callback',
        ]);
    }

    /**
     * Isi sesi seolah-olah /auth/sso baru saja dibuka.
     *
     * @param  array<string, mixed>  $ubah
     * @return array<string, mixed>
     */
    protected function sesiSso(array $ubah = []): array
    {
        return [SsoController::SESI_PERMINTAAN => array_replace([
            'state' => 'state-uji',
            'nonce' => 'nonce-uji',
            'verifier' => str_repeat('v', 64),
            'ingat' => false,
        ], $ubah)];
    }

    /**
     * id_token bertanda tangan kunci uji. Klaim bernilai null dihapus. Seperti SSO sungguhan (lcobucci/jwt),
     * iat & exp berupa pecahan berisi mikrodetik.
     *
     * @param  array<string, mixed>  $klaim
     */
    protected function idToken(array $klaim = [], string $kunci = 'utama', ?string $kid = null): string
    {
        $isi = array_filter(array_replace([
            'iss' => 'https://sso.test',
            'aud' => 'client-uji',
            'sub' => '500',
            'iat' => now()->getTimestamp() + 0.123456,
            'exp' => now()->addMinutes(15)->getTimestamp() + 0.123456,
            'nonce' => 'nonce-uji',
            'name' => 'Pengguna SSO Uji',
            'is_aktif' => true,
        ], $klaim), fn ($nilai) => $nilai !== null);

        return JWT::encode($isi, self::kunciRsa($kunci)['pribadi'], 'RS256', $kid);
    }

    private ?string $idTokenTiruan = null;

    /** @var array<string, mixed>|null */
    private ?array $jwksTiruan = null;

    private bool $portalSsoTerpasang = false;

    /**
     * Tiru endpoint token (mengembalikan $idToken) dan JWKS (bawaan: hanya kunci 'utama'). Boleh dipanggil
     * lagi di test yang sama untuk mengganti token berikutnya (stub Http::fake yang pertama selalu menang,
     * jadi stub hanya didaftarkan sekali dan isinya dibaca saat dipanggil).
     *
     * @param  array<string, mixed>|null  $jwks
     */
    protected function tiruPortalSso(string $idToken, ?array $jwks = null): void
    {
        $this->idTokenTiruan = $idToken;
        $this->jwksTiruan = $jwks ?? $this->jwks();

        if ($this->portalSsoTerpasang) {
            return;
        }

        $this->portalSsoTerpasang = true;

        Http::fake([
            'sso.test/oauth/token' => fn () => Http::response([
                'token_type' => 'Bearer',
                'expires_in' => 900,
                'access_token' => 'access-token-uji',
                'refresh_token' => 'refresh-token-uji',
                'id_token' => $this->idTokenTiruan,
            ]),
            'sso.test/.well-known/jwks.json' => fn () => Http::response($this->jwksTiruan),
        ]);
    }

    /**
     * @param  list<string>  $kunci
     * @param  array<string, string>  $kid  nama kunci => kid
     * @return array{keys: list<array<string, string>>}
     */
    protected function jwks(array $kunci = ['utama'], array $kid = []): array
    {
        return ['keys' => array_map(
            fn (string $nama) => self::kunciRsa($nama)['jwk'] + (isset($kid[$nama]) ? ['kid' => $kid[$nama]] : []),
            $kunci,
        )];
    }

    /**
     * Pasangan kunci RSA 2048 bit, dibuat sekali per proses untuk setiap nama.
     *
     * @return array{pribadi: string, jwk: array<string, string>}
     */
    protected static function kunciRsa(string $nama = 'utama'): array
    {
        if (isset(self::$kunciRsaUji[$nama])) {
            return self::$kunciRsaUji[$nama];
        }

        // PHP di Windows sering tidak menemukan openssl.cnf; config minimal sudah cukup untuk membuat kunci.
        $cnf = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sso-uji-openssl.cnf';
        if (! is_file($cnf)) {
            file_put_contents($cnf, "[req]\ndistinguished_name = dn\n[dn]\n");
        }

        $kunci = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $cnf]);
        if ($kunci === false || ! openssl_pkey_export($kunci, $pribadi, null, ['config' => $cnf])) {
            throw new RuntimeException('Gagal membuat kunci RSA uji: '.openssl_error_string());
        }

        // Buang sisa pesan galat OpenSSL (berkas config bawaan tidak ditemukan) agar tidak terbaca pemanggil lain.
        while (openssl_error_string() !== false) {
            // kosongkan antrean
        }

        $rincian = openssl_pkey_get_details($kunci);
        $b64url = fn (string $biner) => rtrim(strtr(base64_encode($biner), '+/', '-_'), '=');

        return self::$kunciRsaUji[$nama] = [
            'pribadi' => (string) $pribadi,
            'jwk' => [
                'kty' => 'RSA',
                'alg' => 'RS256',
                'use' => 'sig',
                'n' => $b64url($rincian['rsa']['n']),
                'e' => $b64url($rincian['rsa']['e']),
            ],
        ];
    }
}
