<?php

use App\Http\Controllers\Web\AkunController;
use App\Http\Controllers\Web\DeteksiController;
use App\Http\Controllers\Web\GedungController;
use App\Http\Controllers\Web\HariLiburController;
use App\Http\Controllers\Web\IzinPegawaiController;
use App\Http\Controllers\Web\JamKerjaController;
use App\Http\Controllers\Web\JenisCutiController;
use App\Http\Controllers\Web\KuotaCutiController;
use App\Http\Controllers\Web\PantauController;
use App\Http\Controllers\Web\PengajuanKoreksiController;
use App\Http\Controllers\Web\PenggunaController;
use App\Http\Controllers\Web\PenyetujuController;
use App\Http\Controllers\Web\PersetujuanController;
use App\Http\Controllers\Web\PresensiController;
use App\Http\Controllers\Web\RekapController;
use App\Http\Controllers\Web\SsoController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Antarmuka web Presensi Pegawai (Laravel + Inertia + React, sesi login)
|--------------------------------------------------------------------------
| Halaman di resources/js/Pages. Logika sama dengan REST API (routes/api.php): app/Services.
| Middleware `can:` hanya menyaring menu; cakupan unit/pegawai diperiksa CakupanPetugas (PLAN 3.2).
*/

Route::middleware('guest')->group(function () {
    Route::get('login', [AkunController::class, 'halamanLogin'])->name('login');
    Route::post('login', [AkunController::class, 'login'])->middleware('throttle:login')->name('login.store');

    // Login lewat portal SSO yayasan (config/sso.php, PLAN 4.6). /auth/callback = redirect URI terdaftar di SSO.
    Route::get('auth/sso', [SsoController::class, 'masuk'])->name('sso.masuk');
    Route::get('auth/callback', [SsoController::class, 'callback'])->name('sso.callback');
});

Route::middleware(['auth', 'aktif'])->group(function () {
    Route::post('logout', [AkunController::class, 'logout'])->name('logout');

    Route::get('/', [AkunController::class, 'dasbor'])->name('dasbor');

    /* ------------------------------------------------------------------ akun sendiri */
    Route::redirect('akun', 'akun/profil');
    Route::get('akun/profil', [AkunController::class, 'profil'])->name('profil.edit');
    Route::put('akun/profil', [AkunController::class, 'simpanProfil'])->name('profil.update');
    Route::get('akun/kata-sandi', [AkunController::class, 'kataSandi'])->name('kata-sandi.edit');
    Route::put('akun/kata-sandi', [AkunController::class, 'simpanKataSandi'])->name('kata-sandi.update');
    Route::get('akun/tampilan', [AkunController::class, 'tampilan'])->name('tampilan');

    /* ------------------------------------------------------------------ Presensi (pegawai yang wajib presensi) */
    Route::middleware('can:presensi-mandiri')->group(function () {
        Route::get('presensi', [PresensiController::class, 'index'])->name('presensi.index');
        Route::post('presensi', [PresensiController::class, 'store'])->middleware('throttle:10,1')->name('presensi.store');

        Route::post('izin', [IzinPegawaiController::class, 'store'])->name('izin.store');
        Route::post('izin/{izin}', [IzinPegawaiController::class, 'update'])->whereNumber('izin')->name('izin.update');

        Route::get('koreksi', [PengajuanKoreksiController::class, 'index'])->name('koreksi.index');
        Route::post('koreksi', [PengajuanKoreksiController::class, 'store'])->name('koreksi.store');
    });

    // Halaman Izin & Cuti: pegawai (pengajuan sendiri) dan petugas (dinas luar massal).
    Route::get('izin', [IzinPegawaiController::class, 'index'])->name('izin.index');
    // batalkan: pemilik; setujui/tolak: penyetuju (CakupanPetugas).
    Route::patch('izin/{izin}/{aksi}', [IzinPegawaiController::class, 'proses'])->whereNumber('izin')->whereIn('aksi', ['batalkan', 'setujui', 'tolak'])->name('izin.proses');
    Route::get('izin/{izin}/bukti', [IzinPegawaiController::class, 'bukti'])->whereNumber('izin')->name('izin.bukti');
    Route::patch('koreksi/{pengajuan}/{aksi}', [PengajuanKoreksiController::class, 'proses'])->whereNumber('pengajuan')->whereIn('aksi', ['batalkan', 'setujui', 'tolak'])->name('koreksi.proses');
    Route::get('koreksi/{pengajuan}/bukti', [PengajuanKoreksiController::class, 'bukti'])->whereNumber('pengajuan')->name('koreksi.bukti');

    /* ------------------------------------------------------------------ Kepegawaian */
    Route::get('persetujuan', [PersetujuanController::class, 'index'])->middleware('can:persetujuan')->name('persetujuan.index');

    Route::middleware('can:pantau')->group(function () {
        Route::get('pantau', [PantauController::class, 'index'])->name('pantau.index');
        Route::get('rekap', [RekapController::class, 'index'])->name('rekap.index');
        Route::get('rekap/ekspor', [RekapController::class, 'ekspor'])->name('rekap.ekspor');
        Route::get('kuota-cuti', [KuotaCutiController::class, 'index'])->name('kuota-cuti.index');
        Route::get('kuota-cuti/ekspor', [KuotaCutiController::class, 'ekspor'])->name('kuota-cuti.ekspor');
    });

    Route::middleware('can:koreksi-langsung')->group(function () {
        Route::put('pantau/koreksi', [PantauController::class, 'koreksi'])->name('pantau.koreksi');
        Route::delete('pantau/koreksi/{koreksi}', [PantauController::class, 'hapusKoreksi'])->name('pantau.koreksi.destroy');
        Route::post('izin/dinas', [IzinPegawaiController::class, 'dinas'])->name('izin.dinas');
    });

    /* ------------------------------------------------------------------ Deteksi anomali (sprint ML) */
    Route::middleware('can:deteksi-anomali')->prefix('deteksi')->name('deteksi.')->group(function () {
        Route::get('anomali', [DeteksiController::class, 'anomali'])->name('anomali.index');
        Route::get('anomali/{deteksi}', [DeteksiController::class, 'detailAnomali'])->whereNumber('deteksi')->name('anomali.show');
        Route::put('anomali/{deteksi}/tinjauan', [DeteksiController::class, 'tinjauAnomali'])->whereNumber('deteksi')->name('anomali.tinjau');
        Route::get('titip-absen', [DeteksiController::class, 'titipAbsen'])->name('titip-absen.index');
        Route::get('titip-absen/{indikasi}', [DeteksiController::class, 'detailTitipAbsen'])->whereNumber('indikasi')->name('titip-absen.show');
        Route::put('titip-absen/{indikasi}/tinjauan', [DeteksiController::class, 'tinjauTitipAbsen'])->whereNumber('indikasi')->name('titip-absen.tinjau');
        Route::get('riwayat', [DeteksiController::class, 'riwayat'])->name('riwayat');
        Route::post('jalankan', [DeteksiController::class, 'jalankan'])->middleware('throttle:6,1')->name('jalankan');
    });

    /* ------------------------------------------------------------------ Pengaturan */
    Route::middleware('can:lihat-jam-kerja')->group(function () {
        Route::get('pengaturan/jam-kerja', [JamKerjaController::class, 'index'])->name('jam-kerja.index');
        Route::get('pengaturan/hari-libur', [HariLiburController::class, 'index'])->name('hari-libur.index');
    });
    Route::middleware('can:lihat-penyetuju')->group(function () {
        Route::get('pengaturan/penyetuju', [PenyetujuController::class, 'index'])->name('penyetuju.index');
        Route::get('pengaturan/jenis-cuti', [JenisCutiController::class, 'index'])->name('jenis-cuti.index');
    });

    Route::middleware('can:kelola-pengaturan')->group(function () {
        Route::post('pengaturan/jam-kerja', [JamKerjaController::class, 'store'])->name('jam-kerja.store');
        Route::put('pengaturan/jam-kerja/{sesi}', [JamKerjaController::class, 'update'])->name('jam-kerja.update');
        Route::post('pengaturan/jam-kerja/{sesi}/ganti', [JamKerjaController::class, 'ganti'])->name('jam-kerja.ganti');
        Route::delete('pengaturan/jam-kerja/{sesi}', [JamKerjaController::class, 'destroy'])->name('jam-kerja.destroy');

        Route::post('pengaturan/hari-libur', [HariLiburController::class, 'store'])->name('hari-libur.store');
        Route::put('pengaturan/hari-libur/{libur}', [HariLiburController::class, 'update'])->name('hari-libur.update');
        Route::delete('pengaturan/hari-libur/{libur}', [HariLiburController::class, 'destroy'])->name('hari-libur.destroy');

        Route::post('pengaturan/penyetuju', [PenyetujuController::class, 'store'])->name('penyetuju.store');
        Route::delete('pengaturan/penyetuju/{penyetuju}', [PenyetujuController::class, 'destroy'])->name('penyetuju.destroy');

        Route::post('pengaturan/jenis-cuti', [JenisCutiController::class, 'store'])->name('jenis-cuti.store');
        Route::put('pengaturan/jenis-cuti/{jenis}', [JenisCutiController::class, 'update'])->name('jenis-cuti.update');
        Route::delete('pengaturan/jenis-cuti/{jenis}', [JenisCutiController::class, 'destroy'])->name('jenis-cuti.destroy');

        Route::post('kuota-cuti/penyesuaian', [KuotaCutiController::class, 'penyesuaian'])->name('kuota-cuti.penyesuaian');
        Route::patch('izin/{izin}/persingkat', [IzinPegawaiController::class, 'persingkat'])->whereNumber('izin')->name('izin.persingkat');
        Route::post('izin/{izin}/hitung-ulang', [IzinPegawaiController::class, 'hitungUlang'])->whereNumber('izin')->name('izin.hitung-ulang');
    });

    /* ------------------------------------------------------------------ Master (dari MDM) */
    Route::get('master/gedung', [GedungController::class, 'index'])->middleware('can:lihat-gedung')->name('gedung.index');
    Route::get('master/pengguna', [PenggunaController::class, 'index'])->middleware('can:lihat-pengguna')->name('pengguna.index');

    Route::middleware('can:kelola-pengguna')->group(function () {
        Route::post('master/pengguna', [PenggunaController::class, 'store'])->name('pengguna.store');
        Route::put('master/pengguna/{pengguna}', [PenggunaController::class, 'update'])->name('pengguna.update');
        Route::delete('master/pengguna/{pengguna}', [PenggunaController::class, 'destroy'])->name('pengguna.destroy');
        Route::put('master/pengguna/{pengguna}/riwayat-unit/{riwayat}', [PenggunaController::class, 'ubahRiwayatUnit'])->name('pengguna.riwayat-unit.update');
        Route::post('master/sinkronisasi', [PenggunaController::class, 'sinkronkan'])->middleware('throttle:6,1')->name('sinkronisasi.store');
    });
});

// Alamat yang tidak dikenal tetap melewati middleware web (sesi, props bersama Inertia) agar
// halaman 404 tampil di dalam tata letak aplikasi, bukan halaman kosong.
Route::fallback(fn () => abort(404));
