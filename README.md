# Presensi Pegawai (Laravel + Inertia + React)

Presensi datang/pulang guru & karyawan Yayasan Putra Harapan dengan GPS + geofence gedung, izin/sakit/cuti/dinas
luar, koreksi, pantau, rekap, dan API untuk Keuangan & BI. Rencana lengkap: [`../PLAN-PRESENSI-PEGAWAI.md`](../PLAN-PRESENSI-PEGAWAI.md).

- Pegawai, unit, dan gedung (beserta area) **dibaca** dari Master Data (MDM); tidak dibuat/diubah di sini.
- Login pegawai diteruskan ke MDM (`POST /auth/login`); kata sandi tidak disimpan. Admin IT memakai akun lokal.
- Status kehadiran **dihitung**, tidak disimpan: izin yang disetujui belakangan langsung mengubah alpa.
- Penyetuju per unit dan jenis & kuota cuti adalah **modul sementara** (PLAN 7.5) yang bisa dipindah.

Stack: Laravel 13, Inertia 3, React 19, TypeScript, Tailwind 4 + shadcn/ui, Leaflet, Sanctum, MySQL 8.

## Menjalankan

```bash
# MySQL: CREATE DATABASE presensi; CREATE DATABASE presensi_test;
composer install
npm install
cp .env.example .env            # MDM_DRIVER=fake: memakai fixture, tanpa server MDM
php artisan key:generate
php artisan migrate --seed      # fake: data demo (PresensiDemoSeeder); http: lihat "Tersambung ke Master Data sungguhan"
composer run dev                # atau: php artisan serve + npm run dev
```

### Data demo

`PresensiDemoSeeder` menyinkronkan fixture `database/fixtures/master-data` (6 unit, 8 gedung, 24 karyawan), lalu
membuat jam kerja per unit (PLAN 5.1), hari libur, jenis cuti (PLAN 5.6), dan ±5 minggu riwayat: presensi GPS,
terlambat, alpa, cuti, sakit, dinas luar massal, izin ditolak, koreksi langsung, pengajuan koreksi menunggu.

Kata sandi semua akun fixture: `password` (`MDM_FAKE_PASSWORD`, hanya `MDM_DRIVER=fake`).

| Login | Siapa | Untuk mencoba |
|---|---|---|
| `admin@presensi.test` | Admin lokal (IT) | Pengguna & sinkronisasi, semua pengaturan, rekap semua unit |
| `pegawai14@putraharapan.sch.id` | Sri Mulyani, staf SMA + hak **sdm** | Memproses semua pengajuan, kuota cuti, jam kerja |
| `pegawai23@putraharapan.sch.id` | Ketua yayasan (**pimpinan**), tidak wajib presensi | Pantau/rekap semua unit, penyetuju cadangan |
| `pegawai1@putraharapan.sch.id` | Kepala SD (**kepala unit**), penyetuju bawaan SD | Persetujuan SD (ada cuti & koreksi menunggu) |
| `pegawai8@putraharapan.sch.id` | Guru SMP, **penyetuju** SMP yang ditunjuk | Persetujuan & koreksi langsung SMP (H+2) |
| `pegawai7@putraharapan.sch.id` | Guru SMP (Nur Hidayah) | Presensi, riwayat, cuti tahunan + penyesuaian |
| `pegawai2@putraharapan.sch.id` | Guru SD | Lupa presensi pulang → pengajuan koreksi |
| `pegawai3@putraharapan.sch.id` | Guru SD, masuk Maret 2026 | Cuti tahunan belum berhak (masa kerja) |
| `pegawai13@putraharapan.sch.id` | Guru SMA honorer | Jenis cuti yang tidak berlaku untuk honorer |
| `0091234567`, `ortu.suparman`, `superadmin` | Siswa, orang tua, backoffice MDM | Ditolak: "Aplikasi ini untuk guru & karyawan" |

NIP/NUPTK juga bisa dipakai sebagai login (lihat `karyawan.json`).

### Tersambung ke Master Data sungguhan

Seperti SiBoard, aplikasi bisa menarik unit, bangunan, dan pegawai dari server Master Data yayasan:

1. Minta admin Master Data membuat token di `https://mdm.putraharapan.my.id/api-tokens` (mis. bernama `presensi`).
   Satu token per aplikasi (DEPLOYMENT.md Master Data bagian 11); token hanya dipakai untuk GET.
2. Isi `.env`:

   ```dotenv
   MDM_DRIVER=http
   MDM_API_BASE_URL=https://mdm.putraharapan.my.id/api/v1
   MDM_API_TOKEN=sk-yayasan-ph-...
   PRESENSI_MULAI=2026-12-07   # hari pertama dipakai; kosong = hari sebelumnya sejak tanggal masuk terhitung alpa
   ```

3. `php artisan config:clear && php artisan migrate:fresh --seed` menjalankan `MasterDataSungguhanSeeder`: admin
   lokal, contoh jenis cuti, sinkronisasi, dan contoh jam kerja untuk unit berkode PG, TK, SD, SMP, SMA, BOARDING.
   Bila token belum terpasang saat seeding, isi token lalu jalankan
   `php artisan master:sinkron && php artisan db:seed --class=JamKerjaDemoSeeder`.
4. Login admin `admin@presensi.test` / `password`. Pegawai memakai akun Master Data masing-masing: email atau
   username (biasanya NIP/NUPTK) dengan kata sandi Master Data.

Catatan:

- Data demo dan data asli tidak boleh tercampur, karena ID pegawai fixture (1–24) bisa sama dengan ID pegawai asli.
  Bila isi database berasal dari sumber lain, sinkronisasi dan login pegawai ditolak (`PenjagaSumber`) dan
  penyebabnya tampil di panel sinkronisasi (menu Pengguna). Pindah `fake` ↔ `http` = `migrate:fresh --seed`.
- Presensi GPS hanya bisa di gedung yang area-nya sudah digambar di Master Data (menu Bangunan). Jumlah gedung
  tanpa area tampil di panel sinkronisasi.
- Unit yang kodenya tidak dikenal contoh jam kerja diatur sendiri di Pengaturan → Jam Kerja.

## Mencoba presensi GPS

Browser hanya memberi lokasi di `https://` atau `localhost`. Area gedung demo ada di sekitar titik peta bawaan
(`PRESENSI_PETA_LAT/LNG`). Untuk mencoba dari laptop, timpa lokasi di DevTools Chrome (⋮ → More tools → Sensors →
Location) dengan titik di dalam area gedung unit pegawai, mis. Gedung SD `-7.42405, 109.2300` atau Gedung SMP
`-7.42605, 109.2296`. Di luar area, server menolak dan menyebut perkiraan jarak.

Jendela presensi mengikuti jam server. Untuk melihat kartu "dibuka", login pada jam kerja contoh (mis. Datang SD
06.15–07.30) atau ubah jam di Pengaturan → Jam Kerja.

## Pemeriksaan

```bash
composer test            # Pint, PHPStan level 7, PHPUnit (DB presensi_test, MDM ditiru Http::fake)
composer test:frontend   # Prettier, oxlint, tsc
npm run build            # tsc + vite build + scripts/cek-bundel.mjs (gagal bila React/Inertia termuat dua kali)
```

Skenario uji PLAN 12 ada di `tests/Feature`:

| Kode | Test |
|---|---|
| G01–G03, G12, G18 | `PresensiTest` |
| G04, G10, G16, G17 | `JadwalTest` |
| G05–G07, susulan H+2, dinas massal | `IzinPegawaiTest` |
| G08, koreksi langsung | `KoreksiTest` |
| G09, G21–G23 | `HakAksesTest` |
| G11, G14–G16, G19 | `SinkronisasiTest` |
| G13 | `LoginTest` |
| G20, CSV | `RekapIntegrasiTest` |
| G24–G28 | `CutiTest` |
| Semua halaman per peran | `HalamanTest` |
| Deteksi fake GPS & titip absen, ekspor dataset, hak akses (ml-service ditiru) | `DeteksiTest`, `DeteksiDemoTest` |
| Data sintetis di atas area gedung (titik di dalam poligon, label, hapus & pulihkan riwayat) | `DataSintetisTest` |

## Deteksi anomali (ML)

Batch mingguan menilai presensi minggu lalu (Senin–Minggu) dengan dua deteksi, hasilnya ditinjau admin & SDM di
menu **Deteksi**. Presensi tidak pernah diblokir oleh hasil ini.

| Jenis | Cara | Lokasi |
|---|---|---|
| Fake GPS | Presensi pegawai dikirim ke `../ml-service` (`POST /v1/deteksi`); isolation forest pada varians koordinat per pegawai per minggu. Label `normal` / `anomali` / `data_kurang` (< `DETEKSI_MIN_PRESENSI`) | `Services/Deteksi/{KlienMl,DeteksiFakeGps}` |
| Titip absen | Aturan, tanpa ML: dua pegawai berbeda, tanggal sama, jarak ≤ `TITIP_ABSEN_JARAK_METER`, selisih ≤ `TITIP_ABSEN_SELISIH_DETIK` | `Services/Deteksi/DeteksiTitipAbsen` |

```bash
# ml-service harus jalan dulu (lihat ../ml-service/README.md)
php artisan presensi:deteksi-mingguan                      # minggu lalu; terjadwal tiap Senin 00.01
php artisan presensi:deteksi-mingguan --minggu=2026-11-30  # minggu tertentu (Senin)
php artisan presensi:ekspor-dataset --dari=2026-09-01 --sampai=2026-11-30   # CSV untuk melatih ulang model
```

- Menjalankan ulang minggu yang sama memperbarui hasil tanpa menghapus tinjauan yang sudah ada; satu batch berjalan
  pada satu waktu (cache lock). Tiap batch tercatat di **Deteksi → Riwayat** (status, jumlah, versi model, durasi).
- Selain yang `anomali`, `DETEKSI_SAMPEL_TINJAUAN` (bawaan 5%) hasil `normal` ikut ditandai perlu ditinjau untuk
  mengukur kesalahan model pada data riil (R5).
- Tinjauan (`terkonfirmasi` / `bukan_anomali` + catatan) menjadi label ekspor dataset.
- Bila ml-service mati atau token salah, batch fake GPS dicatat `gagal` dengan pesannya; titip absen tetap jalan.
- Data demo: `PresensiDemoSeeder` menyiapkan minggu lalu dengan satu pegawai berkoordinat konstan dan sepasang
  pegawai yang presensi 25 detik berselisih ±0,5 m pada dua hari.

### Data sintetis di atas Master Data sungguhan

Untuk mencoba menu & deteksi sebelum ada presensi riil, `presensi:data-sintetis` membangkitkan presensi berlabel
untuk pegawai, jam kerja, dan **area gedung hasil sinkronisasi** (titik GPS selalu di dalam poligon). Aturannya sama
dengan `../ml-service/generate_synthetic.py`: simpangan GPS σ ~ U(3, 15) m per pegawai, satu pegawai-minggu per jenis
fake GPS (konstan, jitter, sebagian), dua pasangan titip absen dua hari. Bukan untuk produksi (ditolak).

```bash
# 1. PRESENSI_MULAI di .env dimundurkan ke Senin awal data (mis. 2026-11-02), lalu:
php artisan config:clear
php artisan db:seed --class=JamKerjaDemoSeeder         # bila jam kerja belum ada
php artisan presensi:data-sintetis --minggu=5          # 5 minggu penuh + minggu ini (±1.100 presensi untuk 21 pegawai)
php artisan presensi:deteksi-mingguan --minggu=2026-11-02   # ulangi per minggu
# 2. Selesai mencoba:
php artisan presensi:data-sintetis --hapus             # hapus presensi & hasil deteksinya, pulihkan riwayat unit
#    lalu kembalikan PRESENSI_MULAI dan php artisan config:clear
```

- Presensi sintetis ditandai `DataSintetis/1.0` di `user_agent`; label lengkap (pegawai-minggu fake GPS, pasangan
  titip absen) di `storage/app/private/sintetis/data-sintetis.json` untuk membandingkan hasil deteksi.
- Riwayat unit yang dibuka sinkronisasi dimundurkan ke awal data (atau tanggal masuk) supaya presensi masuk jadwal;
  nilai aslinya disimpan di berkas label dan dipulihkan oleh `--hapus`.
- Benih sama (`--benih`) menghasilkan data sama.

## Peran & menu

Dihitung `App\Services\Akses\CakupanPetugas` (satu-satunya tempat aturan cakupan), dipakai Web & API. `can` di
props hanya menyembunyikan menu.

| Menu | admin | sdm | pimpinan | penyetuju unit | kepala unit | pegawai |
|---|:-:|:-:|:-:|:-:|:-:|:-:|
| Presensi Saya, Izin & Cuti, Koreksi | | ✓ | ✓ | ✓ | ✓ | ✓ |
| Pantau, Rekap, Kuota Cuti (lihat) | semua | semua | semua | unitnya | unitnya | |
| Persetujuan | semua | semua | cadangan | unitnya | bila unit belum punya penyetuju | |
| Koreksi langsung, dinas luar massal | tanpa batas | tanpa batas | | unitnya, H+2 | | |
| Jam Kerja & Hari Libur | ubah | ubah | lihat | lihat | lihat | |
| Penyetuju & Jenis Cuti | ubah | ubah | lihat | | | |
| Gedung, Pengguna | ubah | lihat | | | | |
| Deteksi (anomali, titip absen, riwayat) | ✓ | ✓ | | | | |

Peran turunan dari MDM: `kepala_sekolah` → kepala unit, `ketua_yayasan` → pimpinan. `sdm` dan `wajib_presensi`
diatur admin dan tidak tertimpa sinkronisasi.

## Aturan inti

| Aturan | Lokasi |
|---|---|
| Siapa wajib sesi apa pada tanggal berapa (unit & kategori per tanggal dari riwayat unit, libur per unit, `tanggal_masuk`, `PRESENSI_MULAI`) | `Services/Presensi/JadwalSesi` |
| Status: koreksi → presensi GPS → izin disetujui yang beririsan jendela → belum/alpa; menit terlambat; ringkasan & persen | `Services/Presensi/StatusKehadiran` |
| Catat presensi: sesi milik saya hari ini, jendela jam server, sekali per sesi, akurasi, ray casting + toleransi | `Services/Presensi/LayananPresensi::catat()` |
| Bentrok jam kerja, lokasi sah bawaan, "ganti mulai tanggal" tanpa mengubah rekap lama | `Services/Presensi/LayananSesiPresensi` |
| Penyetuju: ditunjuk → kepala sekolah → sdm & pimpinan; tidak menyetujui milik sendiri | `Services/Persetujuan/PenyetujuLokal` (interface `PenentuPenyetuju`) |
| Kuota cuti: jatah + penyesuaian − terpakai − menunggu, per periode, hari kerja/kalender | `Services/Cuti/KuotaCutiLokal` (interface `SumberKuotaCuti`), `HitungHariCuti`, `PeriodeCuti` |

Rumus persen (usulan, wajib disepakati tertulis): hadir (termasuk dinas luar) ÷ (hari wajib − izin − sakit − cuti).
Status hari = sesi datang; sesi pulang dilaporkan sebagai "pulang tidak tercatat".

## Kontrak API

Header `Authorization: Bearer <token>` dari `POST /api/v1/auth/login` (`login`, `password`, `perangkat`). Respons
`{"data": …}`; aksi `{"message", "data"}`; galat `{"message", "errors"}` (422) atau `{"message"}` (401/403/404/409).

| Method & path | Siapa |
|---|---|
| `GET auth/me`, `GET auth/profil-master`, `POST auth/logout`, `PUT auth/password` | semua |
| `GET referensi`, `GET dasbor` | semua |
| `GET presensi/hari-ini`, `GET presensi/riwayat?bulan=Y-m`, `POST presensi` | wajib presensi |
| `GET/POST izin`, `POST izin/{id}` (ubah, multipart), `GET koreksi`, `POST koreksi` | wajib presensi |
| `PATCH izin/{id}/{batalkan\|setujui\|tolak}`, `PATCH koreksi/{id}/{…}`, `GET izin/{id}/bukti` | pemilik / penyetuju |
| `GET persetujuan`, `GET pantau?tanggal&unit`, `GET rekap?dari&sampai&unit` | sesuai cakupan |
| `PUT pantau/koreksi`, `POST izin/dinas` | admin, sdm, penyetuju unit |

Pengaturan (jam kerja, libur, penyetuju, jenis cuti, pengguna) hanya lewat antarmuka web.

### Integrasi Keuangan & BI (PLAN 7.3)

`GET /api/v1/integrasi/kehadiran-pegawai?dari=2026-11-01&sampai=2026-11-30&unit=SMP` dengan
`Authorization: Bearer <KEUANGAN_TOKEN | BI_DASHBOARD_TOKEN>` (rentang maks. 31 hari). Per pegawai, dikunci
`master_karyawan_id`: ringkasan (hari wajib, hadir, terlambat + menit, dinas luar, izin, sakit, cuti, alpa, pulang
tidak tercatat, koreksi manual, persen), `cuti_tahunan`, dan `harian` (jam & status datang/pulang, sumber
gps/manual/izin). Angkanya sama dengan rekap web karena keduanya memakai `RekapPegawai` → `StatusKehadiran`.

## Integrasi Master Data

`MasterDataClient` adalah satu-satunya pintu ke MDM (`HttpMasterDataClient`; `FakeMasterDataClient` membaca fixture).

| Perintah | Isi |
|---|---|
| `php artisan master:sinkron [--bagian=unit --bagian=gedung --bagian=pegawai]` | Terjadwal `MDM_JADWAL_SINKRON` (01.00). Unit, gedung (area GeoJSON → poligon `[lat, lng]`), pegawai (`/karyawan?include_guru=1`); mutasi/nonaktif membuka/menutup riwayat unit; pegawai hilang dicek `GET /karyawan/{id}` (404 = dihapus) |
| `php artisan master:ekspor-fixture` | Salin data MDM dev/staging ke fixture (tanpa data pribadi sensitif) |
| `php artisan cuti:tutup-periode [periode]` | Bawa sisa cuti maks. `CUTI_BAWA_SISA_MAKS` hari ke periode berikutnya (0 = hangus) |
| `php artisan cuti:ekspor`, `php artisan penyetuju:ekspor` | Ekspor modul sementara (JSON, kunci `master_karyawan_id` / `master_unit_id`) |

Isi database hanya boleh dari satu sumber: sumber sinkronisasi sukses terakhir (`fake`/`http`) harus sama dengan
`MDM_DRIVER`, selain itu sinkronisasi dicatat gagal dan login pegawai ditolak (`PenjagaSumber`). Admin lokal
tetap bisa masuk.

Kolom milik aplikasi ini: `users.role` (admin/sdm), `users.wajib_presensi`, tanggal di riwayat unit (dibetulkan
admin bila tanggal mutasi sebenarnya berbeda). Selebihnya ditimpa sinkronisasi. Detail pegawai yang hanya
ditampilkan (kontak, tempat/tanggal lahir) diambil dari `GET /karyawan/{id}` saat dibuka dan tidak disimpan.

## Login SSO

PLAN 4.6, sama dengan SiBoard. Tombol **Masuk dengan Akun Yayasan** memakai portal SSO yayasan
(`https://sso.putraharapan.my.id`, repo `Yayasan-Putra-Harapan/sso`, OpenID Connect); kata sandi pegawai diperiksa portal
ke Master Data dan tidak pernah lewat aplikasi ini. Form kata sandi tetap ada (admin lokal dan cadangan). Tombolnya baru
muncul bila `SSO_CLIENT_ID` dan `SSO_CLIENT_SECRET` terisi.

1. `GET /auth/sso` → portal `/oauth/authorize` (state, nonce, PKCE S256).
2. `GET /auth/callback` → state dicocokkan, code ditukar di `/oauth/token`, id_token diverifikasi (RS256 + JWKS,
   `iss`, `aud`, `exp`, `nonce`).
3. `sub` = `users.id` MDM → `GET /users/{id}` (token `MDM_API_TOKEN`) → `LayananAkun::masuk()`, jadi akun siswa, orang tua,
   dan backoffice MDM ditolak dengan pesan yang sama seperti login form. Bila MDM mati, pegawai yang pernah masuk
   (cermin dengan `master_user_id`) tetap boleh masuk.
4. Logout pegawai yang masuk lewat SSO juga mengakhiri sesi portal, lalu kembali ke halaman login.

REST API (`POST /api/v1/auth/login`) tetap memakai kata sandi. Mendaftarkan aplikasi di portal (sekali, oleh admin SSO):
Presensi Pegawai sudah ada di `config/sso.php` repo SSO (`php artisan sso:clients`), atau tambahkan lewat Panel Admin SSO >
Aplikasi dengan URL `https://presensi.putraharapan.my.id` (redirect URI = URL + `/auth/callback`). Lalu **Rotasi Secret**,
salin Client ID & Secret ke `.env`, dan `php artisan optimize`.

## Konfigurasi `.env`

| Kunci | Isi |
|---|---|
| `MDM_DRIVER`, `MDM_API_BASE_URL`, `MDM_API_TOKEN`, `MDM_WEB_URL` | `http` di produksi; token aplikasi Presensi dari admin MDM |
| `SSO_BASE_URL`, `SSO_INTERNAL_URL` | Portal SSO (issuer, harus sama persis dengan `iss`); alamat server-ke-server untuk token & JWKS, kosong = `SSO_BASE_URL` |
| `SSO_CLIENT_ID`, `SSO_CLIENT_SECRET`, `SSO_REDIRECT_URI` | Dari Panel Admin SSO (kosong = tombol SSO disembunyikan); redirect kosong = `APP_URL/auth/callback` |
| `PRESENSI_MULAI` | Tanggal aplikasi mulai dipakai; sebelum itu tidak ada alpa |
| `PRESENSI_AKURASI_MAKS_METER`, `PRESENSI_TOLERANSI_METER` | Batas akurasi GPS (kosong = tanpa batas); toleransi jarak di luar poligon (0 = tidak ada) |
| `PRESENSI_BATAS_KOREKSI_HARI` | H+n untuk izin susulan, pengajuan koreksi, koreksi langsung penyetuju (bawaan 2) |
| `CUTI_AWAL_PERIODE`, `CUTI_BAWA_SISA_MAKS` | `01-01` (tahun kalender) atau `07-01` (tahun ajaran); sisa yang dibawa |
| `KEUANGAN_TOKEN`, `BI_DASHBOARD_TOKEN` | Token integrasi (pisahkan koma saat rotasi) |
| `ADMIN_AWAL_*` | Admin lokal pertama (`AdminSeeder`) |
| `ML_SERVICE_URL`, `ML_SERVICE_TOKEN`, `ML_SERVICE_TIMEOUT` | ml-service; token = entri `presensi=...` di `ML_SERVICE_TOKENS` ml-service |
| `DETEKSI_MIN_PRESENSI`, `DETEKSI_SAMPEL_TINJAUAN` | Minimal presensi seminggu agar dinilai (3); porsi hasil normal yang ikut ditinjau (0,05) |
| `TITIP_ABSEN_JARAK_METER`, `TITIP_ABSEN_SELISIH_DETIK` | Aturan titip absen (2 m, 60 detik) |

## Deploy

Satu aplikasi PHP (PHP-FPM + Nginx, document root `public/`), mengikuti "Aplikasi 2 s/d 10" di `DEPLOYMENT.md` MDM.

| Langkah | Catatan |
|---|---|
| `.env` produksi | `APP_ENV=production`, `APP_DEBUG=false`, `APP_TIMEZONE=Asia/Jakarta`, DB, `MDM_DRIVER=http` + token, `PRESENSI_MULAI`, `SSO_CLIENT_ID` + `SSO_CLIENT_SECRET` |
| Build aset | `npm ci && npm run build` |
| Rilis | `php artisan migrate --force && php artisan optimize` |
| Admin pertama | isi `ADMIN_AWAL_EMAIL` & `ADMIN_AWAL_PASSWORD` (produksi: ≥ 12 karakter, huruf besar & kecil, angka, simbol), `php artisan db:seed --class=AdminSeeder --force`, lalu kosongkan sandinya di `.env` |
| Data awal | `php artisan master:sinkron`, lalu isi jam kerja, hari libur, penyetuju, dan jenis cuti (`php artisan db:seed --class=JenisCutiSeeder --force` untuk contoh awal) |
| Scheduler | cron `* * * * * php artisan schedule:run` |

Wajib HTTPS karena presensi memakai `navigator.geolocation`.

## Peta kode

| Bagian | Lokasi |
|---|---|
| Route | `routes/web.php` (Inertia), `routes/api.php` (REST), `routes/console.php` (jadwal) |
| Layanan | `app/Services/{Akses,Akun,Cuti,Deteksi,Kepegawaian,MasterData,Persetujuan,Presensi}`, `LayananDasbor`, `Referensi` |
| Validasi | `app/Http/Requests/{Akun,Master,Presensi,Kepegawaian,Pengaturan}` |
| Controller | `app/Http/Controllers/Web/*`, `app/Http/Controllers/Api/V1/*`, `Api/V1/Integrasi/KehadiranPegawaiApiController` |
| Hasil aksi & galat | `app/Support/Hasil.php`, `app/Exceptions/AksiDitolak.php`, `bootstrap/app.php` |
| Gate menu & binding modul sementara | `app/Providers/AppServiceProvider.php` |
| Halaman | `resources/js/Pages/{Presensi,Kepegawaian,Pengaturan,Master,Akun,Deteksi}`, menu di `Components/navigasi-aplikasi.tsx` |
| Peta & GPS | `Components/presensi/peta-presensi.tsx`, `hooks/use-lokasi.ts`, `lib/geo.ts` (tampilan saja; keputusan di server) |
| Fixture & tiruan MDM | `database/fixtures/master-data/*.json`, `tests/Concerns/{TiruMasterData,DataPresensi}.php` |
| Login SSO | `config/sso.php`, `app/Services/Sso/KlienSso.php` (disalin dari SiBoard), `Web/SsoController`, `LayananAkun::masukLewatSso()`, tiruan portal `tests/Concerns/TiruSso.php` |
