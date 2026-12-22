<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\DataPresensi;
use Tests\TestCase;

/** Login (PLAN 4.1): pegawai lewat Master Data, admin lokal, penolakan akun non-pegawai (G13). */
class LoginTest extends TestCase
{
    use DataPresensi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 7));
        $this->tiruMasterDariFixture();
    }

    public function test_guru_login_dengan_nip_lewat_master_data_dan_cermin_dibuat(): void
    {
        $nip = $this->karyawanTiruan[6]['nip']; // karyawan 7, Nur Hidayah

        $this->post('/login', ['login' => $nip, 'password' => 'password'])->assertRedirect('/');

        $user = User::query()->where('master_karyawan_id', 7)->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(1007, $user->master_user_id);
        $this->assertSame('SMP', $user->unit?->kode);
        $this->assertNull($user->password);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), 'auth/logout')); // token MDM langsung dicabut
    }

    public function test_api_login_mengembalikan_token_dan_peran(): void
    {
        $this->postJson('/api/v1/auth/login', ['login' => 'pegawai1@putraharapan.sch.id', 'password' => 'password'])
            ->assertOk()
            ->assertJsonStructure(['token', 'user' => ['id', 'peran', 'can']])
            ->assertJsonPath('user.peran', ['kepala_unit', 'pegawai'])
            ->assertJsonPath('user.can.pantau', true);
    }

    /** @return array<string, array{string, string}> */
    public static function bukanPegawai(): array
    {
        return [
            'siswa' => ['0091234567', 'sebagai siswa'],
            'orang tua' => ['ortu.suparman', 'sebagai orang tua/wali'],
            'backoffice MDM' => ['superadmin', 'sebagai akun pengelola Master Data'],
        ];
    }

    #[DataProvider('bukanPegawai')]
    public function test_g13_akun_bukan_pegawai_ditolak_dengan_pesan_jelas(string $login, string $pesan): void
    {
        $this->post('/login', ['login' => $login, 'password' => 'password'])
            ->assertSessionHasErrors(['login' => "Aplikasi ini untuk guru & karyawan. Akun Anda terdaftar di Master Data {$pesan}."]);
        $this->assertGuest();
    }

    public function test_g13_pesan_pegawai_dihapus(): void
    {
        $this->post('/login', ['login' => 'terhapus', 'password' => 'password'])
            ->assertSessionHasErrors(['login' => 'Aplikasi ini untuk guru & karyawan. Akun Anda terdaftar di Master Data sebagai pegawai yang sudah dihapus dari Master Data.']);
    }

    public function test_sandi_salah_nonaktif_dan_master_data_mati(): void
    {
        $this->post('/login', ['login' => 'pegawai7@putraharapan.sch.id', 'password' => 'salah'])->assertSessionHasErrors(['login' => 'NIP/email atau kata sandi salah.']);
        $this->post('/login', ['login' => 'pegawai5@putraharapan.sch.id', 'password' => 'password'])
            ->assertSessionHasErrors(['login' => 'Akun Anda berstatus non-aktif di Master Data. Hubungi admin yayasan.']);

        $this->masterMati = true;
        $this->post('/login', ['login' => 'pegawai7@putraharapan.sch.id', 'password' => 'password'])
            ->assertSessionHasErrors(['login' => 'Server Master Data sedang tidak dapat dihubungi, jadi login belum bisa diperiksa. Coba lagi beberapa saat lagi.']);
    }

    public function test_admin_lokal_login_tanpa_master_data(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'admin@presensi.test']);
        $this->masterMati = true;

        $this->post('/login', ['login' => 'admin@presensi.test', 'password' => 'password'])->assertRedirect('/');
        $this->assertAuthenticatedAs($admin);
    }
}
