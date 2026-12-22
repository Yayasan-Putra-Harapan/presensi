<?php

/*
|--------------------------------------------------------------------------
| Login SSO Yayasan Putra Harapan (OpenID Connect) - PLAN 4.6
|--------------------------------------------------------------------------
|
| Portal SSO (repo Yayasan-Putra-Harapan/sso, https://sso.putraharapan.my.id) memeriksa kata sandi ke
| Master Data lalu menerbitkan id_token. Aplikasi ini hanya menerima identitas (`sub` = users.id Master
| Data), lalu menarik akunnya dari Master Data (GET /users/{id}) dan masuk lewat LayananAkun::masuk(),
| sama seperti login form. Kata sandi pegawai tidak pernah lewat aplikasi ini.
|
| Tombol "Masuk dengan Akun Yayasan" baru muncul bila SSO_CLIENT_ID dan SSO_CLIENT_SECRET terisi.
| Keduanya didapat dari Panel Admin SSO > Aplikasi (secret hanya tampil sekali; bisa dirotasi).
| Redirect URI yang didaftarkan di SSO: URL aplikasi + /auth/callback.
|
*/

// Variabel yang ditulis kosong (SSO_REDIRECT_URI=) dianggap tidak diisi: pakai nilai bawaan.
$urlAplikasi = rtrim((string) env('APP_URL', 'http://localhost'), '/');
$url = rtrim((string) (env('SSO_BASE_URL') ?: 'https://sso.putraharapan.my.id'), '/');

return [

    // Alamat yang dibuka browser sekaligus issuer: harus sama persis dengan klaim `iss` id_token.
    'url' => $url,

    // Alamat server-ke-server untuk token & JWKS (mis. http://app_sso di jaringan Docker). Kosong = `url`.
    'url_internal' => rtrim((string) (env('SSO_INTERNAL_URL') ?: $url), '/'),

    'client_id' => env('SSO_CLIENT_ID'),

    'client_secret' => env('SSO_CLIENT_SECRET'),

    // Harus sama persis dengan redirect URI yang terdaftar di SSO.
    'redirect' => env('SSO_REDIRECT_URI') ?: $urlAplikasi.'/auth/callback',

    // `mdm` memberi klaim role/unit/is_aktif; identitas tetap diambil ulang dari Master Data.
    'scope' => 'openid profile email mdm',

    'timeout' => (int) env('SSO_TIMEOUT', 10),

    // Lama kunci publik SSO (JWKS) disimpan di cache, dalam detik. Kunci diambil ulang bila tanda tangan gagal.
    'cache_jwks' => (int) env('SSO_CACHE_JWKS', 3600),

];
