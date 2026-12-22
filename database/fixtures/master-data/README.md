# Fixture Master Data

Tiruan respons API Master Data (MDM) untuk development, demo, seeder, test, dan `MDM_DRIVER=fake`. Bentuknya sama
dengan Resource MDM (`{"data": [...]}`), jadi bisa diganti hasil `php artisan master:ekspor-fixture`.

| Berkas | Meniru | Isi |
|---|---|---|
| `units.json` | `GET /api/v1/units` | PG, TK, SD, SMP, SMA, BOARDING (id sama dengan seeder MDM) |
| `karyawan.json` | `GET /api/v1/karyawan?include_guru=1` dan `GET /karyawan/{id}` | 24 pegawai lintas unit; kontak & tanggal lahir **fiktif** |
| `bangunan.json` | `GET /api/v1/bangunan` | 8 gedung; area (GeoJSON Polygon `[lng, lat]`) untuk PG, TK, SD (gedung utama), SMP, SMA (bentuk L), asrama putra |
| `login.json` | `POST /auth/login` untuk akun non-pegawai | Superadmin & operator MDM, siswa, orang tua, pegawai yang sudah dihapus |

Semua akun masuk dengan kata sandi `MDM_FAKE_PASSWORD` (bawaan `password`) memakai NIP, NUPTK, atau email
(`pegawai{id}@putraharapan.sch.id`). `users.id` MDM tiruan untuk pegawai = 1000 + `karyawan.id`.

## Kasus yang sengaja ada

| Karyawan | Kasus | Hasil di aplikasi ini |
|---|---|---|
| 1, 6, 11, 15, 17, 19 | `[guru, kepala_sekolah]` di tiap unit | kategori guru + **kepala unit** (penyetuju bawaan unitnya) |
| 5 | Staf SD nonaktif | tidak disalin |
| 3 | Guru SD, `tanggal_masuk` 2 Maret 2026 | wajib presensi sejak tanggal itu; cuti tahunan belum berhak (masa kerja 12 bulan) |
| 10 | `[staf, guru]` | kategori guru |
| 13, 24 | Status `honorer` | cuti tahunan (khusus tetap & kontrak) tidak muncul |
| 19–22 | Unit BOARDING: musyrif, pustakawan | pegawai biasa di sini; tugas asrama di SiBoard |
| 23 | `ketua_yayasan`, dititipkan di unit SD (M2) | **pimpinan**; seeder demo mematikan `wajib_presensi` |
| login 700 | `karyawan_id` terisi, `karyawan` null | ditolak: pegawai sudah dihapus |
| Gedung `GDG-SD-B`, `GDG-ASR-PI` | Tanpa area | tidak bisa dipilih sebagai lokasi sah |

Test (`tests/Concerns/TiruMasterData.php`) memakai berkas yang sama lewat `Http::fake`, lalu mengubahnya di memori
untuk skenario mutasi, nonaktif, dihapus (404), dan area berubah. Bila fixture diganti hasil ekspor, sesuaikan
nomor karyawan di `PresensiDemoSeeder`, `tests/Concerns/DataPresensi.php`, dan test.

## Memperbarui dari server Master Data

```bash
# .env: MDM_API_BASE_URL dan MDM_API_TOKEN mengarah ke Master Data dev/staging
php artisan master:ekspor-fixture
```

NIK, alamat, dan data keluarga tidak ikut diekspor. `login.json` tidak diekspor (akun asli tidak boleh masuk repo).
