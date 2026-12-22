<?php

$tanggal = fn (mixed $nilai): ?string => is_string($nilai) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $nilai) === 1 ? $nilai : null;

return [

    /*
    |--------------------------------------------------------------------------
    | Tanggal aplikasi mulai dipakai
    |--------------------------------------------------------------------------
    |
    | Pegawai tidak wajib presensi (tidak dihitung alpa) sebelum tanggal ini, supaya pegawai lama
    | tidak terhitung alpa sebelum aplikasi ada (PLAN 4.2). Kosong = sejak `tanggal_masuk` pegawai.
    |
    */
    'mulai' => $tanggal(env('PRESENSI_MULAI')),

    /*
    |--------------------------------------------------------------------------
    | GPS
    |--------------------------------------------------------------------------
    |
    | akurasi_maks_meter : presensi dengan coords.accuracy lebih besar dari nilai ini ditolak.
    |                      Kosong = tidak dibatasi; akurasi tetap disimpan.
    | toleransi_meter    : titik di luar poligon tetapi paling jauh n meter dari batasnya tetap
    |                      diterima (GPS meleset di dalam ruangan). 0 = harus di dalam poligon.
    |
    */
    'akurasi_maks_meter' => is_numeric(env('PRESENSI_AKURASI_MAKS_METER'))
        ? (float) env('PRESENSI_AKURASI_MAKS_METER')
        : null,

    'toleransi_meter' => max(0.0, (float) env('PRESENSI_TOLERANSI_METER', 0)),

    /*
    |--------------------------------------------------------------------------
    | Batas koreksi & izin susulan
    |--------------------------------------------------------------------------
    |
    | Penyetuju unit mengoreksi kehadiran, dan pegawai mengajukan izin susulan / koreksi, paling
    | lambat H+n setelah tanggalnya. Admin & sdm tidak dibatasi.
    |
    */
    'batas_koreksi_hari' => (int) env('PRESENSI_BATAS_KOREKSI_HARI', 2),

    /*
    |--------------------------------------------------------------------------
    | Riwayat & rekap
    |--------------------------------------------------------------------------
    */
    'riwayat_maks_bulan' => (int) env('PRESENSI_RIWAYAT_MAKS_BULAN', 12),

    'rekap_maks_hari' => 31,

    /*
    |--------------------------------------------------------------------------
    | Peta
    |--------------------------------------------------------------------------
    |
    | Titik tengah peta bila belum ada poligon untuk dipusatkan (contoh, bukan lahan yayasan).
    |
    */
    'peta' => [
        'lat' => (float) env('PRESENSI_PETA_LAT', -7.4245),
        'lng' => (float) env('PRESENSI_PETA_LNG', 109.2302),
        'zoom' => (int) env('PRESENSI_PETA_ZOOM', 17),
    ],

    /*
    |--------------------------------------------------------------------------
    | Cuti (modul sementara, PLAN 5.6 & 7.5)
    |--------------------------------------------------------------------------
    |
    | awal_periode : "MM-DD" awal periode kuota. 01-01 = tahun kalender, 07-01 = tahun ajaran.
    | bawa_sisa_maks : sisa cuti yang boleh dibawa ke periode berikutnya oleh `cuti:tutup-periode`.
    |                  0 = sisa hangus.
    |
    */
    'cuti' => [
        'awal_periode' => preg_match('/^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', (string) env('CUTI_AWAL_PERIODE', '01-01')) === 1
            ? (string) env('CUTI_AWAL_PERIODE', '01-01')
            : '01-01',
        'bawa_sisa_maks' => max(0, (int) env('CUTI_BAWA_SISA_MAKS', 0)),
    ],

    /*
    |--------------------------------------------------------------------------
    | Deteksi anomali mingguan (sprint ML)
    |--------------------------------------------------------------------------
    |
    | min_presensi          : pegawai dengan presensi < n dalam seminggu diberi label data_kurang
    |                         (satu titik selalu bervariansi nol dan pasti terbaca seperti fake GPS).
    | sampel_tinjauan       : porsi baris `normal` yang diambil acak untuk ditinjau admin, supaya bisa
    |                         diperkirakan berapa anomali yang lolos (recall data riil).
    | titip_absen.jarak     : dua presensi pegawai berbeda berjarak ≤ n meter ...
    | titip_absen.selisih   : ... dan berselisih ≤ n detik dicatat sebagai indikasi titip absen.
    |                         Mulai 2 m & 60 detik, lalu kalibrasi dengan data riil.
    |
    */
    'deteksi' => [
        'min_presensi' => max(1, (int) env('DETEKSI_MIN_PRESENSI', 3)),
        'sampel_tinjauan' => min(1.0, max(0.0, (float) env('DETEKSI_SAMPEL_TINJAUAN', 0.05))),
        'titip_absen' => [
            'jarak_meter' => max(0.0, (float) env('TITIP_ABSEN_JARAK_METER', 2)),
            'selisih_detik' => max(1, (int) env('TITIP_ABSEN_SELISIH_DETIK', 60)),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin lokal pertama (AdminSeeder)
    |--------------------------------------------------------------------------
    |
    | Satu-satunya akun yang tidak berasal dari Master Data. Di produksi email & kata sandi wajib diisi
    | (php artisan db:seed --class=AdminSeeder --force); di luar produksi bawaannya admin@presensi.test.
    |
    */
    'admin_awal' => [
        'nama' => env('ADMIN_AWAL_NAMA', 'Admin Yayasan'),
        'email' => env('ADMIN_AWAL_EMAIL'),
        'password' => env('ADMIN_AWAL_PASSWORD'),
    ],

];
