<?php

use App\Http\Controllers\Api\V1\AuthApiController;
use App\Http\Controllers\Api\V1\Integrasi\KehadiranPegawaiApiController;
use App\Http\Controllers\Api\V1\IzinApiController;
use App\Http\Controllers\Api\V1\KoreksiApiController;
use App\Http\Controllers\Api\V1\PetugasApiController;
use App\Http\Controllers\Api\V1\PresensiApiController;
use App\Http\Controllers\Api\V1\UmumApiController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Presensi Pegawai REST API v1 (token Sanctum)
|--------------------------------------------------------------------------
| Untuk aplikasi mobile dan sistem lain. Antarmuka web memakai routes/web.php (Inertia); logika keduanya
| sama: app/Services. Pengaturan (jam kerja, libur, penyetuju, jenis cuti, pengguna) hanya lewat web.
|
| Header: Authorization: Bearer <token>. Respons: {"data": ...}; aksi {"message", "data"}; galat
| {"message", "errors"} (422) / {"message"} (401/403/404/409).
*/

Route::prefix('v1')->name('api.v1.')->group(function () {
    /* ------------------------------------------------------------------ integrasi sistem (token aplikasi, bukan akun) */
    Route::prefix('integrasi')->name('integrasi.')->middleware('throttle:120,1')->group(function () {
        // Keuangan & BI Dashboard: rekap kehadiran (PLAN 7.3). Token: KEUANGAN_TOKEN, BI_DASHBOARD_TOKEN.
        Route::get('kehadiran-pegawai', [KehadiranPegawaiApiController::class, 'index'])
            ->middleware('integrasi:keuangan,bi_dashboard')
            ->name('kehadiran-pegawai');
    });

    Route::post('auth/login', [AuthApiController::class, 'login'])->middleware('throttle:login')->name('auth.login');

    Route::middleware(['auth:sanctum', 'aktif'])->group(function () {
        Route::get('auth/me', [AuthApiController::class, 'me'])->name('auth.me');
        Route::get('auth/profil-master', [AuthApiController::class, 'profilMaster'])->name('auth.profil-master');
        Route::post('auth/logout', [AuthApiController::class, 'logout'])->name('auth.logout');
        Route::put('auth/password', [AuthApiController::class, 'password'])->name('auth.password');

        Route::get('referensi', [UmumApiController::class, 'referensi'])->name('referensi');
        Route::get('dasbor', [UmumApiController::class, 'dasbor'])->name('dasbor');

        Route::middleware('can:presensi-mandiri')->group(function () {
            Route::get('presensi/hari-ini', [PresensiApiController::class, 'hariIni'])->name('presensi.hari-ini');
            Route::get('presensi/riwayat', [PresensiApiController::class, 'riwayat'])->name('presensi.riwayat');
            Route::post('presensi', [PresensiApiController::class, 'store'])->middleware('throttle:10,1')->name('presensi.store');

            Route::get('izin', [IzinApiController::class, 'index'])->name('izin.index');
            Route::post('izin', [IzinApiController::class, 'store'])->name('izin.store');
            Route::post('izin/{izin}', [IzinApiController::class, 'update'])->whereNumber('izin')->name('izin.update');

            Route::get('koreksi', [KoreksiApiController::class, 'index'])->name('koreksi.index');
            Route::post('koreksi', [KoreksiApiController::class, 'store'])->name('koreksi.store');
        });

        Route::patch('izin/{izin}/{aksi}', [IzinApiController::class, 'proses'])->whereNumber('izin')->whereIn('aksi', ['batalkan', 'setujui', 'tolak'])->name('izin.proses');
        Route::get('izin/{izin}/bukti', [IzinApiController::class, 'bukti'])->whereNumber('izin')->name('izin.bukti');
        Route::patch('koreksi/{pengajuan}/{aksi}', [KoreksiApiController::class, 'proses'])->whereNumber('pengajuan')->whereIn('aksi', ['batalkan', 'setujui', 'tolak'])->name('koreksi.proses');

        Route::get('persetujuan', [PetugasApiController::class, 'persetujuan'])->middleware('can:persetujuan')->name('persetujuan');
        Route::middleware('can:pantau')->group(function () {
            Route::get('pantau', [PetugasApiController::class, 'pantau'])->name('pantau');
            Route::get('rekap', [PetugasApiController::class, 'rekap'])->name('rekap');
        });
        Route::middleware('can:koreksi-langsung')->group(function () {
            Route::put('pantau/koreksi', [KoreksiApiController::class, 'langsung'])->name('pantau.koreksi');
            Route::post('izin/dinas', [IzinApiController::class, 'dinas'])->name('izin.dinas');
        });
    });
});
