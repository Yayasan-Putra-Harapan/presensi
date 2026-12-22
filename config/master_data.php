<?php

/*
|--------------------------------------------------------------------------
| Integrasi Master Data (MDM) Yayasan Putra Harapan
|--------------------------------------------------------------------------
|
| Unit, pegawai (guru & karyawan, termasuk peran), bangunan beserta areanya, dan akun login dimiliki
| Master Data. Aplikasi Presensi Pegawai hanya menyimpan SALINAN BACA-SAJA (tabel cermin `unit`,
| `users`, `gedung`) yang diperbarui lewat sinkronisasi, dan login akun Master Data diteruskan ke
| endpoint /auth/login milik Master Data (PLAN 1 & 4.1).
|
| Nama variabel MDM_API_BASE_URL & MDM_API_TOKEN mengikuti standar komunikasi antar-sistem di
| DEPLOYMENT.md Master Data (bagian 11).
|
*/

return [

    /*
    | http = server Master Data sungguhan.
    | fake = file JSON di `fixtures` (development/demo tanpa server Master Data). Ditolak di produksi.
    */
    'driver' => env('MDM_DRIVER', 'http'),

    // Produksi (jaringan Docker internal): http://app_master_data/api/v1
    'url' => rtrim((string) env('MDM_API_BASE_URL', 'http://localhost:8001/api/v1'), '/'),

    // Token khusus Presensi Pegawai, diterbitkan admin Master Data di /api-tokens. Hanya untuk menarik data (GET).
    'token' => env('MDM_API_TOKEN'),

    // Alamat web Master Data untuk tautan "ubah di Master Data" di antarmuka.
    'web_url' => rtrim((string) env('MDM_WEB_URL', 'https://mdm.putraharapan.my.id'), '/'),

    'timeout' => (int) env('MDM_TIMEOUT', 10),

    // Ukuran halaman saat menarik daftar (Master Data tidak membatasi per_page).
    'per_halaman' => (int) env('MDM_PER_HALAMAN', 100),

    // Nama perangkat yang dikirim ke /auth/login Master Data (tercatat di activity log Master Data).
    'nama_perangkat' => env('MDM_NAMA_PERANGKAT', 'presensi'),

    // Jadwal sinkronisasi otomatis (format cron). Butuh `php artisan schedule:work` atau cron schedule:run.
    'jadwal' => env('MDM_JADWAL_SINKRON', '0 1 * * *'),

    'fixtures' => database_path('fixtures/master-data'),

    // Kata sandi semua akun di fixture (hanya untuk driver fake).
    'fake_password' => env('MDM_FAKE_PASSWORD', 'password'),

];
