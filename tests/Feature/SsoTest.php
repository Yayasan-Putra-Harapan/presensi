<?php

namespace Tests\Feature;

use App\Http\Controllers\Web\SsoController;
use App\Models\User;
use App\Services\Sso\KlienSso;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\DataPresensi;
use Tests\Concerns\TiruSso;
use Tests\TestCase;

/**
 * Login lewat portal SSO yayasan (PLAN 4.6): /auth/sso â†’ portal â†’ /auth/callback â†’ LayananAkun::masuk().
 * Verifikasi id_token diuji lebih lengkap di SsoTest SiBoard (KlienSso yang sama).
 */
class SsoTest extends TestCase
{
    use DataPresensi, RefreshDatabase, TiruSso;

    private const GAGAL_DIPROSES = 'Login lewat akun yayasan gagal diproses. Coba lagi beberapa saat lagi.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 7));
        $this->tiruMasterDariFixture();
        $this->aktifkanSso();
    }

    private function kembaliDariSso(string $kode = 'kode-uji'): TestResponse
    {
        return $this->withSession($this->sesiSso())->get("/auth/callback?code={$kode}&state=state-uji");
    }

    public function test_tombol_sso_hanya_ada_bila_client_dikonfigurasi(): void
    {
        $this->get('/login')->assertInertia(fn (AssertableInertia $p) => $p->component('Auth/Login')->where('sso', true));

        config(['sso.client_id' => null]);

        $this->get('/login')->assertInertia(fn (AssertableInertia $p) => $p->where('sso', false));
        $this->get('/auth/sso')->assertNotFound();
    }

    public function test_masuk_mengarahkan_ke_portal_sso_dengan_pkce(): void
    {
        $alamat = (string) $this->get('/auth/sso')->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url($alamat, PHP_URL_QUERY), $q);
        $sesi = session(SsoController::SESI_PERMINTAAN);

        $this->assertStringStartsWith('https://sso.test/oauth/authorize?', $alamat);
        $this->assertSame('client-uji', $q['client_id']);
        $this->assertSame($sesi['state'], $q['state']);
        $this->assertSame(KlienSso::tantangan($sesi['verifier']), $q['code_challenge']);
        $this->assertFalse($sesi['ingat']);
    }

    public function test_guru_masuk_lewat_sso_dan_cermin_pegawai_dibuat(): void
    {
        $this->tiruPortalSso($this->idToken(['sub' => '1007'])); // karyawan 7, Nur Hidayah (SMP)

        $this->kembaliDariSso()->assertRedirect('/');

        $user = User::query()->where('master_karyawan_id', 7)->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(1007, $user->master_user_id);
        $this->assertSame('SMP', $user->unit?->kode);
        $this->assertNull($user->password);
        $this->assertTrue(session(SsoController::SESI_MASUK_SSO));

        Http::assertSent(fn (Request $r) => $r->url() === 'https://sso.test/oauth/token'
            && $r['code'] === 'kode-uji' && $r['client_secret'] === 'rahasia-client-uji' && $r['code_verifier'] === str_repeat('v', 64));
        Http::assertSent(fn (Request $r) => $r->url() === 'https://mdm.test/api/v1/users/1007'
            && $r->hasHeader('Authorization', 'Bearer token-presensi-uji'));
        // Tanpa kata sandi, tidak ada login ke Master Data.
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'auth/login'));
    }

    /** @return array<string, array{string, string}> */
    public static function bukanPegawai(): array
    {
        return [
            'siswa' => ['500', 'sebagai siswa'],
            'orang tua' => ['600', 'sebagai orang tua/wali'],
            'backoffice MDM' => ['1', 'sebagai akun pengelola Master Data'],
            'pegawai dihapus' => ['700', 'sebagai pegawai yang sudah dihapus dari Master Data'],
        ];
    }

    #[DataProvider('bukanPegawai')]
    public function test_akun_bukan_pegawai_ditolak_dengan_pesan_yang_sama_dengan_login_form(string $sub, string $pesan): void
    {
        $this->tiruPortalSso($this->idToken(['sub' => $sub]));

        $this->kembaliDariSso()
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['sso' => "Aplikasi ini untuk guru & karyawan. Akun Anda terdaftar di Master Data {$pesan}."]);

        $this->assertGuest();
    }

    public function test_pegawai_nonaktif_atau_akun_tidak_ada_ditolak(): void
    {
        $this->tiruPortalSso($this->idToken(['sub' => '1005'])); // karyawan 5 nonaktif
        $this->kembaliDariSso('a')->assertSessionHasErrors(['sso' => 'Akun Anda berstatus non-aktif di Master Data. Hubungi admin yayasan.']);

        $this->tiruPortalSso($this->idToken(['sub' => '9999']));
        $this->kembaliDariSso('b')->assertSessionHasErrors(['sso' => 'Akun Anda tidak ditemukan di Master Data. Hubungi admin yayasan.']);

        $this->assertGuest();
    }

    public function test_master_data_mati_hanya_pegawai_yang_pernah_masuk_yang_bisa_masuk(): void
    {
        // Masuk pertama kali saat Master Data hidup: master_user_id tercatat di cermin.
        $this->tiruPortalSso($this->idToken(['sub' => '1007']));
        $this->kembaliDariSso('a')->assertRedirect('/');
        $guru = User::query()->where('master_user_id', 1007)->sole();
        $this->post('/logout');
        $this->assertGuest();

        $this->masterMati = true;

        $this->kembaliDariSso('b')->assertRedirect('/');
        $this->assertAuthenticatedAs($guru);
        $this->post('/logout');

        $this->tiruPortalSso($this->idToken(['sub' => '1008']));
        $this->kembaliDariSso('c')->assertSessionHasErrors([
            'sso' => 'Server Master Data sedang tidak dapat dihubungi, jadi akun Anda belum bisa diperiksa. Coba lagi beberapa saat lagi.',
        ]);
        $this->assertGuest();
    }

    /** @return array<string, array{array<string, mixed>, 1?: string}> */
    public static function tokenTidakSah(): array
    {
        return [
            'aplikasi lain (aud)' => [['sub' => '1007', 'aud' => 'client-siboard']],
            'nonce lain' => [['sub' => '1007', 'nonce' => 'nonce-lain']],
            'ditandatangani kunci lain' => [['sub' => '1007'], 'lain'],
        ];
    }

    /** @param  array<string, mixed>  $klaim */
    #[DataProvider('tokenTidakSah')]
    public function test_id_token_tidak_sah_ditolak(array $klaim, string $kunci = 'utama'): void
    {
        $this->tiruPortalSso($this->idToken($klaim, $kunci));

        $this->kembaliDariSso()->assertSessionHasErrors(['sso' => self::GAGAL_DIPROSES]);

        $this->assertGuest();
        $this->assertNull(User::query()->where('master_karyawan_id', 7)->first());
    }

    public function test_state_tidak_cocok_ditolak(): void
    {
        $this->withSession($this->sesiSso())
            ->get('/auth/callback?code=kode-uji&state=lain')
            ->assertSessionHasErrors(['sso' => 'Sesi login sudah kedaluwarsa atau tidak cocok. Silakan ulangi masuk dengan akun yayasan.']);

        $this->assertGuest();
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'sso.test'));
    }

    public function test_logout_setelah_sso_ikut_keluar_dari_portal_sso(): void
    {
        $this->tiruPortalSso($this->idToken(['sub' => '1007']));
        $this->kembaliDariSso()->assertRedirect('/');

        $respons = $this->post('/logout', [], ['X-Inertia' => 'true'])->assertStatus(409);

        $this->assertSame(
            'https://sso.test/oauth/logout?client_id=client-uji&post_logout_redirect_uri=https%3A%2F%2Faplikasi.test%2Fauth%2Fcallback&state=keluar',
            $respons->headers->get('X-Inertia-Location'),
        );
        $this->assertGuest();

        $this->get('/auth/callback?state=keluar')->assertRedirect('/login');
        $this->get('/login')->assertInertia(fn (AssertableInertia $p) => $p->where('status', 'Anda sudah keluar dari akun yayasan.'));
    }

    public function test_admin_lokal_logout_biasa(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/logout', [], ['X-Inertia' => 'true'])->assertRedirect('/login');
    }
}
