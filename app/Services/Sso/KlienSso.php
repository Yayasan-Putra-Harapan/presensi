<?php

namespace App\Services\Sso;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Firebase\JWT\SignatureInvalidException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use JsonException;
use Throwable;

/**
 * Klien OpenID Connect untuk portal SSO yayasan (Authorization Code + PKCE S256, client rahasia).
 *
 *   GET  {url}/oauth/authorize          browser diarahkan ke sini (state, nonce, code_challenge)
 *   POST {url_internal}/oauth/token     tukar code → id_token (client_secret_post + code_verifier)
 *   GET  {url_internal}/.well-known/jwks.json   kunci publik RS256 (disimpan di cache)
 *   GET  {url}/oauth/logout             RP-initiated logout (client_id + post_logout_redirect_uri)
 *
 * id_token SSO saat ini tidak membawa header `kid`, jadi bila JWKS hanya berisi satu kunci, kunci itulah
 * yang dipakai (sesuai dokumentasi SSO). Access token & refresh token tidak dipakai: aplikasi hanya butuh
 * identitas, lalu membuat sesi login sendiri.
 */
final class KlienSso
{
    private const CACHE_JWKS = 'sso:jwks';

    /** Toleransi selisih jam server aplikasi dan SSO untuk exp/iat/nbf, dalam detik. */
    private const TOLERANSI_DETIK = 60;

    public function __construct(
        private readonly string $url,
        private readonly string $urlInternal,
        private readonly ?string $clientId,
        private readonly ?string $clientSecret,
        private readonly string $redirect,
        private readonly string $scope = 'openid profile email mdm',
        private readonly int $timeout = 10,
        private readonly int $cacheJwks = 3600,
    ) {}

    /** @param  array<string, mixed>  $config  isi config/sso.php */
    public static function dariConfig(array $config): self
    {
        $teks = fn (string $kunci): ?string => is_string($config[$kunci] ?? null) && $config[$kunci] !== '' ? $config[$kunci] : null;

        return new self(
            url: (string) $teks('url'),
            urlInternal: $teks('url_internal') ?? (string) $teks('url'),
            clientId: $teks('client_id'),
            clientSecret: $teks('client_secret'),
            redirect: (string) $teks('redirect'),
            scope: $teks('scope') ?? 'openid profile email mdm',
            timeout: (int) ($config['timeout'] ?? 10),
            cacheJwks: (int) ($config['cache_jwks'] ?? 3600),
        );
    }

    /** SSO dipakai bila alamat portal, client ID, client secret, dan redirect URI terisi. */
    public function aktif(): bool
    {
        return $this->url !== '' && $this->redirect !== '' && $this->clientId !== null && $this->clientSecret !== null;
    }

    /** Alamat portal SSO untuk memulai login. */
    public function alamatMasuk(string $state, string $nonce, string $verifier): string
    {
        return $this->url.'/oauth/authorize?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirect,
            'scope' => $this->scope,
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => self::tantangan($verifier),
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Alamat logout portal SSO. SSO lalu kembali ke redirect URI aplikasi (tanpa `code`, state=keluar),
     * karena post_logout_redirect_uri harus sama persis dengan redirect URI yang terdaftar.
     */
    public function alamatKeluar(): string
    {
        return $this->url.'/oauth/logout?'.http_build_query([
            'client_id' => $this->clientId,
            'post_logout_redirect_uri' => $this->redirect,
            'state' => 'keluar',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** PKCE S256: base64url(sha256(verifier)) tanpa padding. */
    public static function tantangan(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /**
     * Tukar authorization code dengan token (server-ke-server) dan kembalikan id_token-nya.
     *
     * @throws GagalSso
     */
    public function tukarKode(string $kode, string $verifier): string
    {
        try {
            $respons = $this->http()->asForm()->post($this->urlInternal.'/oauth/token', [
                'grant_type' => 'authorization_code',
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
                'redirect_uri' => $this->redirect,
                'code' => $kode,
                'code_verifier' => $verifier,
            ]);
        } catch (ConnectionException $e) {
            throw GagalSso::koneksi($this->urlInternal, $e);
        }

        if (! $respons->successful()) {
            throw GagalSso::status($respons->status(), 'oauth/token', $respons->json('error'));
        }

        $idToken = $respons->json('id_token');

        if (! is_string($idToken) || $idToken === '') {
            throw GagalSso::token('respons oauth/token tanpa id_token (pastikan scope openid diminta)');
        }

        return $idToken;
    }

    /**
     * Verifikasi id_token: tanda tangan RS256 dengan JWKS SSO, lalu iss, aud/azp, exp, dan nonce.
     *
     * @throws GagalSso
     */
    public function verifikasi(string $idToken, string $nonce): KlaimSso
    {
        $klaim = $this->dekode($idToken);

        if (($klaim['iss'] ?? null) !== $this->url) {
            throw GagalSso::token('iss tidak sama dengan SSO_BASE_URL');
        }

        $aud = $klaim['aud'] ?? null;
        $daftarAud = array_map(strval(...), array_filter(is_array($aud) ? $aud : [$aud], fn ($a) => is_string($a) || is_int($a)));

        if (! in_array((string) $this->clientId, $daftarAud, true)) {
            throw GagalSso::token('aud bukan client ID aplikasi ini');
        }

        if (count($daftarAud) > 1 && (string) ($klaim['azp'] ?? '') !== (string) $this->clientId) {
            throw GagalSso::token('azp bukan client ID aplikasi ini');
        }

        // SSO (lcobucci/jwt) menulis waktu sebagai pecahan berisi mikrodetik, mis. 1798000000.123456.
        $exp = $klaim['exp'] ?? null;

        if (! is_int($exp) && ! is_float($exp)) {
            throw GagalSso::token('tanpa exp');
        }

        if (! is_string($klaim['nonce'] ?? null) || ! hash_equals($nonce, $klaim['nonce'])) {
            throw GagalSso::token('nonce tidak cocok');
        }

        $sub = $klaim['sub'] ?? null;

        if (! (is_int($sub) && $sub > 0) && ! (is_string($sub) && ctype_digit($sub) && (int) $sub > 0)) {
            throw GagalSso::token('sub bukan ID pengguna Master Data');
        }

        return new KlaimSso(
            masterUserId: (int) $sub,
            nama: is_string($klaim['name'] ?? null) ? $klaim['name'] : null,
            aktif: is_bool($klaim['is_aktif'] ?? null) ? $klaim['is_aktif'] : null,
        );
    }

    /**
     * Tanda tangan diperiksa dengan JWKS dari cache. Bila gagal (kunci SSO mungkin baru dirotasi),
     * JWKS diambil ulang satu kali.
     *
     * @return array<string, mixed>
     *
     * @throws GagalSso
     */
    private function dekode(string $idToken): array
    {
        $kid = $this->kid($idToken);
        $alasan = 'tanda tangan tidak sah';
        $sebab = null;

        foreach ([false, true] as $segarkan) {
            [$jwks, $dariCache] = $this->jwks($segarkan);
            $kunci = $this->pilihKunci($jwks, $kid);

            if ($kunci === null) {
                $alasan = 'kunci penanda tangan tidak ada di JWKS SSO';
            } else {
                try {
                    return $this->dekodeDengan($idToken, $kunci);
                } catch (SignatureInvalidException $e) {
                    $alasan = 'tanda tangan tidak sah';
                    $sebab = $e;
                } catch (Throwable $e) {
                    // Kedaluwarsa, belum berlaku, format rusak, atau algoritma tidak cocok: tidak perlu diulang.
                    throw GagalSso::token($e->getMessage(), $e);
                }
            }

            if (! $dariCache) {
                break;
            }
        }

        throw GagalSso::token($alasan, $sebab);
    }

    /** @return array<string, mixed> */
    private function dekodeDengan(string $idToken, Key $kunci): array
    {
        $sebelumnya = [JWT::$timestamp, JWT::$leeway];
        // Pakai jam aplikasi (now()), bukan time(), supaya konsisten dengan bagian lain aplikasi.
        JWT::$timestamp = now()->getTimestamp();
        JWT::$leeway = self::TOLERANSI_DETIK;

        try {
            $isi = JWT::decode($idToken, $kunci);
        } finally {
            [JWT::$timestamp, JWT::$leeway] = $sebelumnya;
        }

        try {
            $klaim = json_decode(json_encode($isi, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw GagalSso::token('isi token tidak bisa dibaca', $e);
        }

        return is_array($klaim) ? $klaim : [];
    }

    /**
     * @param  array<mixed>  $jwks
     *
     * @throws GagalSso
     */
    private function pilihKunci(array $jwks, ?string $kid): ?Key
    {
        try {
            $daftar = JWK::parseKeySet($jwks, 'RS256');
        } catch (Throwable $e) {
            throw GagalSso::token('JWKS SSO tidak bisa dibaca', $e);
        }

        if ($kid !== null) {
            return $daftar[$kid] ?? null;
        }

        return count($daftar) === 1 ? reset($daftar) : null;
    }

    /** Header `kid` id_token; null bila tidak ada. */
    private function kid(string $idToken): ?string
    {
        $bagian = explode('.', $idToken);

        if (count($bagian) !== 3) {
            throw GagalSso::token('format JWT tidak sah');
        }

        try {
            $header = json_decode(JWT::urlsafeB64Decode($bagian[0]), true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            throw GagalSso::token('header JWT tidak bisa dibaca', $e);
        }

        $kid = is_array($header) ? ($header['kid'] ?? null) : null;

        return is_string($kid) && $kid !== '' ? $kid : null;
    }

    /**
     * @return array{0: array<mixed>, 1: bool} [JWKS, berasal dari cache]
     *
     * @throws GagalSso
     */
    private function jwks(bool $segarkan): array
    {
        if (! $segarkan) {
            $tersimpan = Cache::get(self::CACHE_JWKS);

            if (is_array($tersimpan)) {
                return [$tersimpan, true];
            }
        }

        $alamat = $this->urlInternal.'/.well-known/jwks.json';

        try {
            $respons = $this->http()->get($alamat);
        } catch (ConnectionException $e) {
            throw GagalSso::koneksi($this->urlInternal, $e);
        }

        $jwks = $respons->json();

        if (! $respons->successful() || ! is_array($jwks) || ! is_array($jwks['keys'] ?? null)) {
            throw GagalSso::status($respons->status(), '.well-known/jwks.json', 'JWKS tidak sesuai');
        }

        Cache::put(self::CACHE_JWKS, $jwks, $this->cacheJwks);

        return [$jwks, false];
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()
            ->timeout($this->timeout)
            ->connectTimeout(min(5, $this->timeout));
    }
}
