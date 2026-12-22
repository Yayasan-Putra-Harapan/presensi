<?php

namespace App\Services\Presensi;

use App\Enums\JenisSesi;
use App\Enums\Kehadiran;
use App\Exceptions\AksiDitolak;
use App\Models\DeteksiAnomali;
use App\Models\Gedung;
use App\Models\Presensi;
use App\Models\RiwayatUnitPegawai;
use App\Models\SesiPresensi;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;

/**
 * Presensi sintetis berlabel di atas pegawai, jam kerja, dan area gedung SUNGGUHAN (hasil sinkronisasi
 * Master Data), untuk uji coba menu & bahan deteksi ML sebelum ada data riil. Bukan untuk produksi.
 *
 * Aturan pembangkitan mengikuti ml-service/generate_synthetic.py supaya polanya sama dengan data latih:
 *  - tiap pegawai punya titik dasar di dalam poligon gedungnya dan simpangan GPS σ ~ U(3, 15) m;
 *    titik di luar poligon diulang paling banyak 5 kali, lalu dibuang (seperti ditolak geofence);
 *  - fake GPS per (pegawai, minggu): konstan (σ = 0), jitter (σ ≤ 0,1 m), sebagian (60–80% dipalsukan);
 *  - titip absen: penitip tidak hadir, temannya presensi untuknya dari HP yang sama 5–60 detik
 *    kemudian, 0–2 m dari titiknya.
 *
 * Riwayat unit pegawai yang baru dibuka sinkronisasi dimundurkan ke awal data supaya presensi masuk
 * jadwal (dan terbaca Pantau/Rekap/Deteksi). Semua yang diubah dicatat di storage/app/private/
 * sintetis/data-sintetis.json; `hapus()` mengembalikannya. Presensi sintetis ditandai di user_agent.
 */
final class DataSintetis
{
    public const PENANDA = 'DataSintetis/1.0';

    public const BERKAS = 'sintetis/data-sintetis.json';

    /** Urutan jenis fake GPS yang ditanam (satu pegawai-minggu per jenis). */
    private const JENIS_FAKE_GPS = ['konstan', 'jitter', 'sebagian'];

    private const PASANGAN_TITIP = 2;

    private const HARI_TITIP = 2;

    private const PERANGKAT = [
        'Mozilla/5.0 (Linux; Android 14; SM-A155F) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36',
        'Mozilla/5.0 (Linux; Android 13; Redmi Note 12) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36',
        'Mozilla/5.0 (Linux; Android 14; CPH2591) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Mobile Safari/537.36',
        'Mozilla/5.0 (Linux; Android 12; vivo 1906) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/129.0 Mobile Safari/537.36',
        'Mozilla/5.0 (iPhone; CPU iPhone OS 17_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.6 Mobile/15E148 Safari/604.1',
    ];

    private const M_PER_DERAJAT = 111_320.0;

    private Randomizer $acak;

    /** @var array<int, array<string, array{0: float, 1: float}>> */
    private array $titikPalsu = [];

    public function __construct(private readonly JadwalSesi $jadwal) {}

    public function ada(): bool
    {
        return Presensi::query()->where('user_agent', 'like', '%'.self::PENANDA.'%')->exists()
            || Storage::disk('local')->exists(self::BERKAS);
    }

    /**
     * @return array{jumlah: int, mulai: string, sampai: string, pegawai: int, riwayat_dimundurkan: int,
     *     per_status: array<string, int>, per_gedung: array<string, int>,
     *     fake_gps: list<array{user_id: int, nama: string, minggu: string, jenis: string, jumlah: int}>,
     *     titip_absen: list<array{penolong: string, penitip: string, tanggal: string, presensi_penolong: int, presensi_penitip: int}>}
     */
    public function buat(CarbonImmutable $mulai, CarbonImmutable $sekarang, int $benih): array
    {
        if ($this->ada()) {
            throw new AksiDitolak('Data sintetis sudah ada. Hapus dulu (presensi:data-sintetis --hapus) sebelum membuat ulang.');
        }

        $mulai = $mulai->startOfDay();
        $presensiMulai = config('presensi.mulai');
        if (is_string($presensiMulai) && $presensiMulai > $mulai->format('Y-m-d')) {
            throw new AksiDitolak("PRESENSI_MULAI ({$presensiMulai}) lebih akhir dari awal data sintetis ({$mulai->format('Y-m-d')}): presensi sebelum tanggal itu tidak masuk jadwal. Ubah PRESENSI_MULAI di .env menjadi {$mulai->format('Y-m-d')}, jalankan `php artisan config:clear`, lalu ulangi.");
        }

        $this->acak = new Randomizer(new Mt19937($benih));

        /** @var Collection<int, User> $pegawai */
        $pegawai = User::query()->pegawai()->aktif()->where('wajib_presensi', true)->orderBy('id')->get();
        if ($pegawai->isEmpty()) {
            throw new AksiDitolak('Belum ada pegawai. Jalankan `php artisan master:sinkron` dulu.');
        }

        return DB::transaction(function () use ($pegawai, $mulai, $sekarang, $benih, $presensiMulai) {
            $cadangan = $this->mundurkanRiwayat($pegawai, $mulai);
            $jadwal = $this->jadwal->untukBanyak($pegawai, $mulai, $sekarang->startOfDay());

            $profil = $this->profil($pegawai, $jadwal);
            if ($profil === []) {
                throw new AksiDitolak('Tidak ada pegawai yang punya jadwal dengan gedung ber-area. Periksa jam kerja dan area gedung.');
            }

            $mingguLengkap = $this->mingguLengkap($mulai, $sekarang);
            $fakeGps = $this->pilihFakeGps($profil, $mingguLengkap);
            $titip = $this->pilihTitip($profil, $jadwal, $mingguLengkap, $fakeGps);

            $dibuat = [];
            $labelTitip = [];
            foreach ($profil as $userId => $p) {
                foreach ($jadwal[$userId] ?? [] as $tanggal => $hari) {
                    $senin = CarbonImmutable::parse($tanggal)->startOfWeek(CarbonInterface::MONDAY)->format('Y-m-d');
                    $jenisPalsu = $fakeGps[$userId][$senin] ?? null;

                    foreach ($hari->sesi as $sesi) {
                        if (isset($titip['penitip'][$userId][$tanggal]) && $sesi->jenis === JenisSesi::Datang) {
                            continue; // penitip tidak hadir; presensinya dibuat temannya di bawah
                        }

                        $hadirPasti = isset($titip['penolong'][$userId][$tanggal]) && $sesi->jenis === JenisSesi::Datang;
                        $presensi = $this->presensiNormal($userId, $p, $sesi, $tanggal, $sekarang, $jenisPalsu, $senin, $hadirPasti);
                        if ($presensi !== null) {
                            $dibuat[] = $presensi;
                        }
                    }
                }
            }

            foreach ($titip['pasangan'] as [$penolongId, $penitipId, $tanggal]) {
                $asal = Presensi::query()->with('sesi')->where('user_id', $penolongId)->whereDate('tanggal', $tanggal)
                    ->whereHas('sesi', fn ($q) => $q->where('jenis', JenisSesi::Datang))->first();
                $sesiPenitip = $jadwal[$penitipId][$tanggal]->sesiJenis(JenisSesi::Datang) ?? null;
                if ($asal === null || $sesiPenitip === null) {
                    continue;
                }

                $titipan = $this->presensiTitipan($asal, $penitipId, $sesiPenitip, $profil[$penolongId]['gedung']);
                if ($titipan === null) {
                    continue;
                }
                $dibuat[] = $titipan;
                $labelTitip[] = [
                    'penolong' => $profil[$penolongId]['nama'],
                    'penitip' => $profil[$penitipId]['nama'],
                    'tanggal' => $tanggal,
                    'presensi_penolong' => $asal->id,
                    'presensi_penitip' => $titipan->id,
                ];
            }

            $labelFake = [];
            foreach ($fakeGps as $userId => $perMinggu) {
                foreach ($perMinggu as $senin => $jenis) {
                    $labelFake[] = [
                        'user_id' => $userId,
                        'nama' => $profil[$userId]['nama'],
                        'minggu' => $senin,
                        'jenis' => $jenis,
                        'jumlah' => count(array_filter($dibuat, fn (Presensi $x) => $x->user_id === $userId
                            && $x->tanggal->startOfWeek(CarbonInterface::MONDAY)->format('Y-m-d') === $senin)),
                    ];
                }
            }

            $perStatus = [];
            $perGedung = [];
            $namaGedung = Gedung::query()->pluck('nama', 'id');
            foreach ($dibuat as $x) {
                $perStatus[$x->status->value] = ($perStatus[$x->status->value] ?? 0) + 1;
                $g = (string) ($namaGedung[$x->gedung_id] ?? '-');
                $perGedung[$g] = ($perGedung[$g] ?? 0) + 1;
            }
            ksort($perGedung);

            $ringkasan = [
                'jumlah' => count($dibuat),
                'mulai' => $mulai->format('Y-m-d'),
                'sampai' => $sekarang->format('Y-m-d'),
                'pegawai' => count($profil),
                'riwayat_dimundurkan' => count($cadangan),
                'per_status' => $perStatus,
                'per_gedung' => $perGedung,
                'fake_gps' => $labelFake,
                'titip_absen' => $labelTitip,
            ];

            Storage::disk('local')->put(self::BERKAS, (string) json_encode([
                'dibuat_at' => $sekarang->toIso8601String(),
                'benih' => $benih,
                'presensi_mulai_saat_dibuat' => $presensiMulai,
                'riwayat_unit_asli' => $cadangan,
                ...$ringkasan,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

            return $ringkasan;
        });
    }

    /**
     * Hapus presensi sintetis (indikasi titip absen ikut terhapus), hasil deteksi minggu-minggu yang kini
     * tanpa presensi, dan kembalikan tanggal riwayat unit.
     *
     * @return array{presensi: int, deteksi: int, riwayat: int}
     */
    public function hapus(): array
    {
        $isi = Storage::disk('local')->exists(self::BERKAS)
            ? json_decode((string) Storage::disk('local')->get(self::BERKAS), true)
            : null;
        $isi = is_array($isi) ? $isi : [];

        return DB::transaction(function () use ($isi) {
            $presensi = Presensi::query()->where('user_agent', 'like', '%'.self::PENANDA.'%')->delete();

            $deteksi = 0;
            if (is_string($isi['mulai'] ?? null) && is_string($isi['sampai'] ?? null)) {
                $tanpaPresensi = DeteksiAnomali::query()
                    ->whereBetween('minggu_mulai', [CarbonImmutable::parse($isi['mulai'])->startOfWeek(CarbonInterface::MONDAY)->format('Y-m-d'), $isi['sampai']])
                    ->get()
                    ->filter(fn (DeteksiAnomali $d) => ! Presensi::query()->where('user_id', $d->user_id)
                        ->whereBetween('tanggal', [$d->minggu_mulai->format('Y-m-d'), $d->minggu_mulai->addDays(6)->format('Y-m-d')])->exists());
                $deteksi = DeteksiAnomali::query()->whereKey($tanpaPresensi->modelKeys())->delete();
            }

            $riwayat = 0;
            foreach ((array) ($isi['riwayat_unit_asli'] ?? []) as $id => $asli) {
                if (is_array($asli)) {
                    $riwayat += RiwayatUnitPegawai::query()->whereKey((int) $id)->update([
                        'mulai' => $asli['mulai'] ?? null,
                        'sumber' => $asli['sumber'] ?? null,
                        'keterangan' => $asli['keterangan'] ?? null,
                    ]);
                }
            }

            Storage::disk('local')->delete(self::BERKAS);

            return ['presensi' => $presensi, 'deteksi' => $deteksi, 'riwayat' => $riwayat];
        });
    }

    /**
     * Riwayat unit pertama tiap pegawai yang dibuka sesudah $mulai dimundurkan ke max($mulai, tanggal_masuk).
     *
     * @param  Collection<int, User>  $pegawai
     * @return array<int, array{mulai: string, sumber: string, keterangan: string|null}> nilai asli per id riwayat
     */
    private function mundurkanRiwayat(Collection $pegawai, CarbonImmutable $mulai): array
    {
        $cadangan = [];
        foreach ($pegawai as $u) {
            $pertama = RiwayatUnitPegawai::query()->where('user_id', $u->id)->orderBy('mulai')->first();
            $tujuan = $u->tanggal_masuk !== null && $u->tanggal_masuk->greaterThan($mulai) ? $u->tanggal_masuk->startOfDay() : $mulai;
            if ($pertama === null || ! $pertama->mulai->greaterThan($tujuan)) {
                continue;
            }

            $cadangan[$pertama->id] = ['mulai' => $pertama->mulai->format('Y-m-d'), 'sumber' => $pertama->sumber->value, 'keterangan' => $pertama->keterangan];
            $pertama->update(['mulai' => $tujuan->format('Y-m-d'), 'keterangan' => 'Dimundurkan untuk data sintetis (presensi:data-sintetis)']);
        }

        return $cadangan;
    }

    /**
     * @param  Collection<int, User>  $pegawai
     * @param  array<int, array<string, JadwalHari>>  $jadwal
     * @return array<int, array{nama: string, unit: int, gedung: Gedung, dasar: array{0: float, 1: float}, sigma: float, hadir: float, telat: float, perangkat: string}>
     */
    private function profil(Collection $pegawai, array $jadwal): array
    {
        $hasil = [];
        foreach ($pegawai as $u) {
            $hari = $jadwal[$u->id] ?? [];
            $pertama = reset($hari);
            if ($pertama === false) {
                continue;
            }

            /** @var Collection<int, Gedung> $gedung */
            $gedung = $pertama->sesi->flatMap(fn (SesiPresensi $s) => $s->gedung)->filter(fn (Gedung $g) => $g->bisaDipakai())->unique('id')->values();
            if ($gedung->isEmpty()) {
                continue;
            }

            $g = $gedung[$this->acak->getInt(0, $gedung->count() - 1)];
            $hasil[$u->id] = [
                'nama' => $u->name,
                'unit' => $pertama->unitId,
                'gedung' => $g,
                'dasar' => $this->titikAcakDalam($g->poligon ?? [], 3.0),
                'sigma' => $this->seragam(3, 15),
                'hadir' => $this->seragam(0.92, 0.99),
                'telat' => $this->seragam(0.03, 0.2),
                'perangkat' => self::PERANGKAT[$this->acak->getInt(0, count(self::PERANGKAT) - 1)].' '.self::PENANDA,
            ];
        }

        return $hasil;
    }

    /** @return list<string> Senin minggu-minggu yang sudah lewat seluruhnya (bahan deteksi) */
    private function mingguLengkap(CarbonImmutable $mulai, CarbonImmutable $sekarang): array
    {
        $hasil = [];
        $batas = $sekarang->startOfWeek(CarbonInterface::MONDAY);
        for ($senin = $mulai->startOfWeek(CarbonInterface::MONDAY); $senin->lessThan($batas); $senin = $senin->addWeek()) {
            if ($senin->greaterThanOrEqualTo($mulai)) {
                $hasil[] = $senin->format('Y-m-d');
            }
        }

        return $hasil;
    }

    /**
     * Satu pegawai-minggu per jenis fake GPS, pegawai berbeda.
     *
     * @param  array<int, array<string, mixed>>  $profil
     * @param  list<string>  $minggu
     * @return array<int, array<string, string>> [user_id => [senin => jenis]]
     */
    private function pilihFakeGps(array $profil, array $minggu): array
    {
        if ($minggu === []) {
            return [];
        }

        $calon = $this->acak->shuffleArray(array_keys($profil));
        $hasil = [];
        foreach (self::JENIS_FAKE_GPS as $i => $jenis) {
            if (! isset($calon[$i])) {
                break;
            }
            $hasil[$calon[$i]][$minggu[$this->acak->getInt(0, count($minggu) - 1)]] = $jenis;
        }

        return $hasil;
    }

    /**
     * Pasangan titip absen: dua pegawai satu unit & satu sesi datang, di minggu lengkap yang bukan minggu
     * fake GPS keduanya; dua hari ketika keduanya dijadwalkan datang.
     *
     * @param  array<int, array{nama: string, unit: int, gedung: Gedung, dasar: array{0: float, 1: float}, sigma: float, hadir: float, telat: float, perangkat: string}>  $profil
     * @param  array<int, array<string, JadwalHari>>  $jadwal
     * @param  list<string>  $minggu
     * @param  array<int, array<string, string>>  $fakeGps
     * @return array{pasangan: list<array{0: int, 1: int, 2: string}>, penitip: array<int, array<string, true>>, penolong: array<int, array<string, true>>}
     */
    private function pilihTitip(array $profil, array $jadwal, array $minggu, array $fakeGps): array
    {
        $hasil = ['pasangan' => [], 'penitip' => [], 'penolong' => []];
        if ($minggu === []) {
            return $hasil;
        }

        $perUnit = [];
        foreach ($profil as $id => $p) {
            $perUnit[$p['unit']][] = $id;
        }
        $unit = array_values(array_filter($perUnit, fn (array $ids) => count($ids) >= 2));
        $unit = $this->acak->shuffleArray($unit);
        $terpakai = [];

        foreach ($unit as $ids) {
            if (count($terpakai) >= self::PASANGAN_TITIP * 2) {
                break;
            }
            $ids = array_values(array_diff($this->acak->shuffleArray($ids), $terpakai));
            if (count($ids) < 2) {
                continue;
            }
            [$penolong, $penitip] = $ids;

            foreach ($this->acak->shuffleArray($minggu) as $senin) {
                if (isset($fakeGps[$penolong][$senin]) || isset($fakeGps[$penitip][$senin])) {
                    continue;
                }

                // Hari ketika keduanya dijadwalkan di sesi datang yang sama.
                $hari = array_values(array_filter(
                    array_map(fn (int $d) => CarbonImmutable::parse($senin)->addDays($d)->format('Y-m-d'), range(0, 6)),
                    fn (string $tgl) => $this->sesiDatangSama($jadwal[$penolong][$tgl] ?? null, $jadwal[$penitip][$tgl] ?? null),
                ));
                if (count($hari) < self::HARI_TITIP) {
                    continue;
                }
                $hari = array_slice($hari, 0, self::HARI_TITIP);

                foreach ($hari as $tgl) {
                    $hasil['pasangan'][] = [$penolong, $penitip, $tgl];
                    $hasil['penitip'][$penitip][$tgl] = true;
                    $hasil['penolong'][$penolong][$tgl] = true;
                }
                $terpakai[] = $penolong;
                $terpakai[] = $penitip;
                break;
            }
        }

        return $hasil;
    }

    private function sesiDatangSama(?JadwalHari $a, ?JadwalHari $b): bool
    {
        $sa = $a?->sesiJenis(JenisSesi::Datang);
        $sb = $b?->sesiJenis(JenisSesi::Datang);

        return $sa !== null && $sb !== null && $sa->id === $sb->id;
    }

    /**
     * @param  array{nama: string, unit: int, gedung: Gedung, dasar: array{0: float, 1: float}, sigma: float, hadir: float, telat: float, perangkat: string}  $p
     */
    private function presensiNormal(int $userId, array $p, SesiPresensi $sesi, string $tanggal, CarbonImmutable $sekarang, ?string $jenisPalsu, string $senin, bool $hadirPasti): ?Presensi
    {
        if (! $hadirPasti && $this->acak->getFloat(0, 1) > $p['hadir']) {
            return null; // alpa
        }

        $tgl = CarbonImmutable::parse($tanggal);
        [$buka, $tutup] = $sesi->jendela($tgl);
        $waktu = $this->waktuPresensi($sesi, $buka, $tutup, $p['telat']);
        if ($waktu->greaterThan($sekarang)) {
            return null;
        }

        $poligon = $p['gedung']->poligon ?? [];
        $palsukan = $jenisPalsu !== null && ($jenisPalsu !== 'sebagian' || $this->acak->getFloat(0, 1) < 0.7);
        if ($palsukan) {
            [$lat, $lng] = $this->titikPalsu($userId, $senin, $p['dasar'], $poligon);
            if ($jenisPalsu === 'jitter') {
                [$lat, $lng] = $this->geser([$lat, $lng], $this->normal(0, 0.05), $this->normal(0, 0.05));
            }
            $akurasi = 3.0;
        } else {
            $titik = null;
            for ($coba = 0; $coba < 5 && $titik === null; $coba++) {
                $t = $this->geser($p['dasar'], $this->normal(0, $p['sigma']), $this->normal(0, $p['sigma']));
                $titik = Geo::titikDalamPoligon($t[0], $t[1], $poligon) ? $t : null;
            }
            if ($titik === null) {
                return null; // ditolak geofence lima kali, pegawai menyerah
            }
            [$lat, $lng] = $titik;
            $akurasi = round($this->seragam(4, 25), 1);
        }

        return $this->simpan($p['perangkat'], $sesi, $p['gedung'], $tanggal, $waktu, $lat, $lng, $akurasi, $userId);
    }

    /**
     * Titik yang dipasang aplikasi pemalsu selama satu minggu: disimpan pegawai saat pernah berada di
     * gedung, jadi dekat titik dasarnya (σ 3 m) dan di dalam area.
     *
     * @param  array{0: float, 1: float}  $dasar
     * @param  array<int, array{0: float, 1: float}>  $poligon
     * @return array{0: float, 1: float}
     */
    private function titikPalsu(int $userId, string $senin, array $dasar, array $poligon): array
    {
        if (! isset($this->titikPalsu[$userId][$senin])) {
            $t = $this->geser($dasar, $this->normal(0, 3), $this->normal(0, 3));
            $this->titikPalsu[$userId][$senin] = Geo::titikDalamPoligon($t[0], $t[1], $poligon) ? $t : $dasar;
        }

        return $this->titikPalsu[$userId][$senin];
    }

    private function presensiTitipan(Presensi $asal, int $penitipId, SesiPresensi $sesi, Gedung $gedung): ?Presensi
    {
        $poligon = $gedung->poligon ?? [];
        for ($coba = 0; $coba < 10; $coba++) {
            $jarak = $this->seragam(0, 2);
            $arah = $this->seragam(0, 2 * M_PI);
            [$lat, $lng] = $this->geser([$asal->latitude, $asal->longitude], $jarak * cos($arah), $jarak * sin($arah));
            if (Geo::titikDalamPoligon($lat, $lng, $poligon)) {
                $waktu = $asal->waktu->addSeconds($this->acak->getInt(5, 60));

                return $this->simpan((string) $asal->user_agent, $sesi, $gedung, $asal->tanggal->format('Y-m-d'), $waktu, $lat, $lng, (float) $asal->akurasi, $penitipId);
            }
        }

        return null;
    }

    private function simpan(string $perangkat, SesiPresensi $sesi, Gedung $gedung, string $tanggal, CarbonImmutable $waktu, float $lat, float $lng, float $akurasi, int $userId): ?Presensi
    {
        if (Presensi::query()->where(['user_id' => $userId, 'sesi_presensi_id' => $sesi->id])->whereDate('tanggal', $tanggal)->exists()) {
            return null; // sudah presensi sungguhan di sesi itu
        }

        return Presensi::query()->create([
            'user_id' => $userId,
            'sesi_presensi_id' => $sesi->id,
            'gedung_id' => $gedung->id,
            'tanggal' => $tanggal,
            'waktu' => $waktu,
            'waktu_perangkat' => $waktu->subSeconds($this->acak->getInt(0, 4)),
            'latitude' => round($lat, 7),
            'longitude' => round($lng, 7),
            'akurasi' => $akurasi,
            'status' => match (true) {
                $sesi->batas_tepat_waktu === null => Kehadiran::Hadir,
                $sesi->tepatWaktu($waktu) => Kehadiran::TepatWaktu,
                default => Kehadiran::Terlambat,
            },
            'user_agent' => $perangkat,
        ]);
    }

    /** Datang: sebagian besar sebelum batas, sebagian terlambat (peluang per pegawai); pulang: 0–90 menit setelah dibuka. */
    private function waktuPresensi(SesiPresensi $sesi, CarbonImmutable $buka, CarbonImmutable $tutup, float $peluangTelat): CarbonImmutable
    {
        $batas = $sesi->batasPada($buka);
        if ($sesi->jenis === JenisSesi::Datang && $batas !== null) {
            $lebar = max(6, (int) $buka->diffInMinutes($batas));
            $menit = $this->acak->getFloat(0, 1) < $peluangTelat
                ? $lebar + $this->acak->getInt(1, 25)
                : $this->acak->getInt(5, $lebar);
        } else {
            $menit = $this->acak->getInt(0, 90);
        }

        $waktu = $buka->addMinutes($menit)->addSeconds($this->acak->getInt(0, 59));

        return $waktu->lessThan($tutup) ? $waktu : $tutup->subMinutes(2);
    }

    /**
     * Titik acak di dalam poligon, minimal $tepi meter dari batasnya (orang jarang presensi di dinding).
     *
     * @param  array<int, array{0: float, 1: float}>  $poligon
     * @return array{0: float, 1: float}
     */
    private function titikAcakDalam(array $poligon, float $tepi): array
    {
        $lat = array_column($poligon, 0);
        $lng = array_column($poligon, 1);
        if ($lat === [] || $lng === []) {
            throw new RuntimeException('Gedung belum punya area.');
        }

        for ($i = 0; $i < 2000; $i++) {
            $t = [$this->seragam(min($lat), max($lat)), $this->seragam(min($lng), max($lng))];
            $semuaDalam = Geo::titikDalamPoligon($t[0], $t[1], $poligon);
            foreach ([[$tepi, 0], [-$tepi, 0], [0, $tepi], [0, -$tepi]] as [$utara, $timur]) {
                [$a, $b] = $this->geser($t, $utara, $timur);
                $semuaDalam = $semuaDalam && Geo::titikDalamPoligon($a, $b, $poligon);
            }
            if ($semuaDalam) {
                return $t;
            }
        }

        throw new RuntimeException('Gagal mengambil titik di dalam poligon gedung (area terlalu kecil?).');
    }

    /**
     * @param  array{0: float, 1: float}  $titik
     * @return array{0: float, 1: float}
     */
    private function geser(array $titik, float $utaraM, float $timurM): array
    {
        return [
            $titik[0] + $utaraM / self::M_PER_DERAJAT,
            $titik[1] + $timurM / (self::M_PER_DERAJAT * cos(deg2rad($titik[0]))),
        ];
    }

    private function seragam(float $dari, float $sampai): float
    {
        return $dari + ($sampai - $dari) * $this->acak->getFloat(0, 1);
    }

    /** Box–Muller. */
    private function normal(float $rerata, float $simpangan): float
    {
        $u = max(1e-12, $this->acak->getFloat(0, 1));
        $v = $this->acak->getFloat(0, 1);

        return $rerata + $simpangan * sqrt(-2 * log($u)) * cos(2 * M_PI * $v);
    }
}
