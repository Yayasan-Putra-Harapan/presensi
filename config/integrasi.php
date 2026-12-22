<?php

$token = fn (string $kunci): array => array_values(array_filter(array_map('trim', explode(',', (string) env($kunci, '')))));

return [

    /*
    |--------------------------------------------------------------------------
    | Token aplikasi lain (sistem ke sistem)
    |--------------------------------------------------------------------------
    |
    | Aplikasi yayasan lain memanggil /api/v1/integrasi/* dengan header
    | "Authorization: Bearer <token>" (PLAN 7.3). Satu token per aplikasi pemanggil, dibuat admin
    | Presensi (mis. `php -r "echo bin2hex(random_bytes(32));"`) lalu diberikan ke tim aplikasi itu.
    | Kosong = integrasi untuk aplikasi itu dimatikan. Pisahkan dengan koma untuk masa transisi ganti
    | token (token lama & baru sama-sama berlaku sementara).
    |
    */

    // Aplikasi Keuangan (repo `finance`): potongan gaji dari rekap kehadiran.
    'keuangan' => [
        'token' => $token('KEUANGAN_TOKEN'),
    ],

    // BI Dashboard (repo `bi-dashboard`): halaman SDM.
    'bi_dashboard' => [
        'token' => $token('BI_DASHBOARD_TOKEN'),
    ],

    /*
    | Layanan deteksi anomali (TA/ml-service, FastAPI), dipakai bersama SiBoard. Dipanggil hanya oleh
    | batch mingguan (presensi:deteksi-mingguan), tidak pernah saat pegawai presensi.
    | Token = entri `presensi=...` di ML_SERVICE_TOKENS milik ml-service.
    */
    'ml_service' => [
        'url' => rtrim((string) env('ML_SERVICE_URL', 'http://ml_service:8001'), '/'),
        'token' => env('ML_SERVICE_TOKEN'),
        'timeout' => (int) env('ML_SERVICE_TIMEOUT', 60),
    ],

];
