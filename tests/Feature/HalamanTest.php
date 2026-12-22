<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Concerns\DataPresensi;
use Tests\TestCase;

/** Semua halaman Inertia terbuka untuk peran yang berhak (smoke test props & komponen). */
class HalamanTest extends TestCase
{
    use DataPresensi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->siapkanPresensi('2026-12-07 07:00:00');
    }

    public function test_halaman_pegawai(): void
    {
        $guru = $this->pegawai(7);

        foreach ([
            '/' => 'Dasbor',
            '/presensi' => 'Presensi/Index',
            '/izin' => 'Kepegawaian/Izin',
            '/koreksi' => 'Kepegawaian/Koreksi',
            '/akun/profil' => 'Akun/Profil',
            '/akun/kata-sandi' => 'Akun/KataSandi',
            '/akun/tampilan' => 'Akun/Tampilan',
        ] as $url => $komponen) {
            $this->actingAs($guru)->get($url)->assertOk()->assertInertia(fn (Assert $p) => $p->component($komponen));
        }

        $this->actingAs($guru)->get('/')->assertInertia(fn (Assert $p) => $p
            ->where('dasbor.presensi.unit.kode', 'SMP')
            ->where('auth.user.can.presensi', true)
            ->where('auth.user.can.pantau', false));

        foreach (['/pantau', '/rekap', '/persetujuan', '/kuota-cuti', '/master/gedung', '/master/pengguna'] as $url) {
            $this->actingAs($guru)->get($url)->assertForbidden();
        }
    }

    public function test_halaman_petugas_dan_admin(): void
    {
        $admin = $this->admin();
        $sdm = $this->jadikanSdm($this->pegawai(14));

        foreach ([
            '/' => 'Dasbor',
            '/pantau' => 'Kepegawaian/Pantau',
            '/rekap' => 'Kepegawaian/Rekap',
            '/persetujuan' => 'Kepegawaian/Persetujuan',
            '/kuota-cuti' => 'Kepegawaian/KuotaCuti',
            '/izin' => 'Kepegawaian/Izin',
            '/pengaturan/jam-kerja' => 'Pengaturan/JamKerja',
            '/pengaturan/hari-libur' => 'Pengaturan/HariLibur',
            '/pengaturan/penyetuju' => 'Pengaturan/Penyetuju',
            '/pengaturan/jenis-cuti' => 'Pengaturan/JenisCuti',
            '/master/gedung' => 'Master/Gedung/Index',
            '/master/pengguna' => 'Master/Pengguna',
        ] as $url => $komponen) {
            $this->actingAs($admin)->get($url)->assertOk()->assertInertia(fn (Assert $p) => $p->component($komponen));
            $this->actingAs($sdm)->get($url)->assertOk();
        }

        $this->actingAs($admin)->get('/presensi')->assertForbidden(); // admin lokal tidak presensi
        $this->actingAs($admin)->get('/pantau')->assertInertia(fn (Assert $p) => $p->has('pantau.baris', 23));
        $this->actingAs($admin)->get('/master/pengguna?riwayat='.$this->pegawai(2)->id)
            ->assertInertia(fn (Assert $p) => $p->missing('riwayatUnit'));
        $this->actingAs($admin)->get('/master/gedung')->assertInertia(fn (Assert $p) => $p->has('gedung', 8)->where('gedung.0.unit.kode', fn ($k) => $k !== null));
    }

    public function test_alamat_tak_dikenal_tampil_sebagai_halaman_404(): void
    {
        $this->get('/alamat-tidak-ada')->assertNotFound()->assertInertia(fn (Assert $p) => $p
            ->component('Galat')
            ->where('auth.user', null));

        $this->getJson('/api/v1/alamat-tidak-ada')->assertNotFound()->assertHeader('Content-Type', 'application/json');

        // Pengguna yang login melihat 404 di dalam tata letak aplikasi (props bersama ikut terkirim).
        $this->actingAs($this->pegawai(7))->get('/alamat-tidak-ada')->assertNotFound()->assertInertia(fn (Assert $p) => $p
            ->component('Galat')
            ->where('status', 404)
            ->where('auth.user.id', $this->pegawai(7)->id));
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertInertia(fn (Assert $p) => $p->component('Auth/Login'));
    }
}
