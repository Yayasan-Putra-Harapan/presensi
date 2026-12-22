<?php

namespace App\Http\Controllers\Web;

use App\Services\Akun\LayananAkun;
use App\Services\MasterData\MasterDataTidakTersedia;
use App\Services\Sso\GagalSso;
use App\Services\Sso\KlienSso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Login lewat portal SSO yayasan (OpenID Connect, config/sso.php, PLAN 4.6). Sama dengan SiBoard.
 *
 *   GET /auth/sso       simpan state + nonce + PKCE verifier di sesi, arahkan ke portal SSO
 *   GET /auth/callback  cocokkan state, tukar code, verifikasi id_token, lalu LayananAkun::masukLewatSso()
 *                       Juga tujuan kembali setelah logout SSO (tanpa code, state=keluar).
 *
 * Kegagalan apa pun kembali ke halaman login dengan pesan di `errors.sso`.
 */
class SsoController extends WebController
{
    /** Kunci sesi permintaan login yang sedang berjalan (state, nonce, verifier, ingat). */
    public const SESI_PERMINTAAN = 'sso_permintaan';

    /** Penanda sesi: pengguna masuk lewat SSO, jadi logout juga mengakhiri sesi portal SSO. */
    public const SESI_MASUK_SSO = 'masuk_lewat_sso';

    public function __construct(
        private readonly KlienSso $sso,
        private readonly LayananAkun $akun,
    ) {}

    public function masuk(Request $request): RedirectResponse
    {
        abort_unless($this->sso->aktif(), 404);

        $permintaan = [
            'state' => Str::random(40),
            'nonce' => Str::random(40),
            'verifier' => Str::random(64),
            'ingat' => $request->boolean('ingat'),
        ];
        $request->session()->put(self::SESI_PERMINTAAN, $permintaan);

        return redirect()->away($this->sso->alamatMasuk($permintaan['state'], $permintaan['nonce'], $permintaan['verifier']));
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless($this->sso->aktif(), 404);

        $permintaan = $request->session()->pull(self::SESI_PERMINTAAN);
        $galat = $request->query('error');

        if (is_string($galat) && $galat !== '') {
            if ($galat !== 'access_denied') {
                Log::warning('Portal SSO menolak permintaan login.', [
                    'error' => $galat,
                    'error_description' => $request->query('error_description'),
                ]);
            }

            return $this->tolak($galat === 'access_denied'
                ? 'Login lewat akun yayasan dibatalkan.'
                : 'Portal SSO menolak permintaan login. Coba lagi beberapa saat lagi.');
        }

        $kode = $request->query('code');

        if (! is_string($kode) || $kode === '') {
            // Kembali dari logout portal SSO, atau alamat ini dibuka langsung.
            $kembali = redirect()->route('login');

            return $request->query('state') === 'keluar'
                ? $kembali->with('status', 'Anda sudah keluar dari akun yayasan.')
                : $kembali;
        }

        $state = $request->query('state');

        if (! is_array($permintaan) || ! is_string($state) || ! is_string($permintaan['state'] ?? null)
            || ! hash_equals($permintaan['state'], $state)) {
            return $this->tolak('Sesi login sudah kedaluwarsa atau tidak cocok. Silakan ulangi masuk dengan akun yayasan.');
        }

        try {
            $idToken = $this->sso->tukarKode($kode, (string) $permintaan['verifier']);
            $klaim = $this->sso->verifikasi($idToken, (string) $permintaan['nonce']);
            $user = $this->akun->masukLewatSso($klaim);
        } catch (GagalSso $e) {
            report($e);

            return $this->tolak('Login lewat akun yayasan gagal diproses. Coba lagi beberapa saat lagi.');
        } catch (MasterDataTidakTersedia $e) {
            report($e);

            return $this->tolak('Server Master Data sedang tidak dapat dihubungi, jadi akun Anda belum bisa diperiksa. Coba lagi beberapa saat lagi.');
        } catch (ValidationException $e) {
            return $this->tolak((string) collect($e->errors())->flatten()->first());
        }

        Auth::guard('web')->login($user, (bool) ($permintaan['ingat'] ?? false));
        $request->session()->regenerate();
        $request->session()->put(self::SESI_MASUK_SSO, true);

        return redirect()->intended(route('dasbor'));
    }

    private function tolak(string $pesan): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['sso' => $pesan]);
    }
}
