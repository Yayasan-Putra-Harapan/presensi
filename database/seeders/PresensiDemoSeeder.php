<?php

namespace Database\Seeders;

use App\Enums\JenisIzin;
use App\Enums\JenisSesi;
use App\Enums\Kehadiran;
use App\Enums\Role;
use App\Enums\StatusPengajuan;
use App\Enums\StatusSinkronisasi;
use App\Models\Gedung;
use App\Models\HariLibur;
use App\Models\IzinPegawai;
use App\Models\JenisCuti;
use App\Models\KoreksiKehadiran;
use App\Models\PengajuanKoreksi;
use App\Models\PenyesuaianKuotaCuti;
use App\Models\PenyetujuUnit;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Models\Unit;
use App\Models\User;
use App\Services\Cuti\HitungHariCuti;
use App\Services\Cuti\PeriodeCuti;
use App\Services\MasterData\FakeMasterDataClient;
use App\Services\MasterData\MasterDataClient;
use App\Services\MasterData\Sinkronisasi;
use App\Services\Presensi\JadwalSesi;
use App\Services\Presensi\StatusKehadiran;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Data demo lengkap untuk development & uji coba (bukan produksi):
 *
 *  1. admin lokal admin@presensi.test / password
 *  2. unit, gedung, pegawai dari fixture Master Data (database/fixtures/master-data)
 *  3. hak sdm (Sri Mulyani), penyetuju SMP (Ahmad Fadli), ketua yayasan tidak wajib presensi
 *  4. jam kerja per unit, hari libur, jenis cuti (contoh PLAN 5.1 & 5.6)
 *  5. riwayat ±5 minggu: presensi GPS, terlambat, alpa, cuti, sakit, dinas luar massal, izin ditolak,
 *     koreksi langsung, pengajuan koreksi menunggu, penyesuaian kuota
 *  6. bahan deteksi minggu lalu: satu pegawai fake GPS, satu pasangan titip absen
 *
 * Login pegawai: NIP/NUPTK/email di karyawan.json, kata sandi MDM_FAKE_PASSWORD (bawaan `password`),
 * dengan MDM_DRIVER=fake. Angka acak memakai benih tetap, jadi hasilnya sama setiap kali di-seed.
 */
class PresensiDemoSeeder extends Seeder
{
    /** master_karyawan_id di karyawan.json */
    private const SDM = 14;            // Sri Mulyani, S.E. (staf SMA, bagian kepegawaian yayasan)

    private const PENYETUJU_SMP = 8;   // Ahmad Fadli, S.Pd.

    private const KETUA_YAYASAN = 23;

    private const BUKTI = 'bukti/izin/demo-surat.png';

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    public function run(Sinkronisasi $sinkronisasi): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('PresensiDemoSeeder berisi data demo dan tidak boleh dijalankan di produksi.');
        }

        // Demo selalu memakai fixture, walaupun MDM_DRIVER=http (DatabaseSeeder hanya memanggilnya bila fake).
        app()->instance(MasterDataClient::class, new FakeMasterDataClient(
            (string) config('master_data.fixtures'),
            (string) config('master_data.fake_password'),
        ));

        $this->call(AdminSeeder::class);

        $riwayat = app(Sinkronisasi::class)->jalankan(Sinkronisasi::BAGIAN, 'seeder');
        $this->command?->line("  Sinkronisasi fixture: {$riwayat->pesan}");

        // Mis. database sudah berisi pegawai dari server Master Data sungguhan (PenjagaSumber).
        if ($riwayat->status !== StatusSinkronisasi::Sukses) {
            throw new RuntimeException("Data demo tidak dibuat: {$riwayat->pesan}");
        }

        $this->hakAkses();
        $this->call([JamKerjaDemoSeeder::class, JenisCutiSeeder::class]);
        $this->hariLibur();

        if (Presensi::query()->exists()) {
            $this->command?->line('  Lewati riwayat demo: sudah ada presensi.');

            return;
        }

        $this->riwayat();
    }

    private function pegawai(int $masterKaryawanId): User
    {
        return User::query()->where('master_karyawan_id', $masterKaryawanId)->first()
            ?? throw new RuntimeException("Pegawai #{$masterKaryawanId} tidak ada di fixture karyawan.json.");
    }

    private function hakAkses(): void
    {
        $this->pegawai(self::SDM)->forceFill(['role' => Role::Sdm])->save();
        $this->pegawai(self::KETUA_YAYASAN)->forceFill(['wajib_presensi' => false])->save();

        $smp = Unit::query()->where('kode', 'SMP')->firstOrFail();
        PenyetujuUnit::query()->firstOrCreate(
            ['unit_id' => $smp->id, 'user_id' => $this->pegawai(self::PENYETUJU_SMP)->id],
            ['keterangan' => 'Wakil kepala bidang kepegawaian (contoh)'],
        );
    }

    private function hariLibur(): void
    {
        $tahun = now()->year;
        $libur = [
            ["{$tahun}-12-25", "{$tahun}-12-25", 'Hari Raya Natal', []],
            [($tahun + 1).'-01-01', ($tahun + 1).'-01-01', 'Tahun Baru Masehi', []],
            [now()->startOfWeek()->subWeek()->addDays(3)->format('Y-m-d'), now()->startOfWeek()->subWeek()->addDays(3)->format('Y-m-d'), 'Class meeting SD (contoh libur satu unit)', ['SD']],
        ];

        foreach ($libur as [$mulai, $selesai, $keterangan, $unit]) {
            if (HariLibur::query()->where('keterangan', $keterangan)->exists()) {
                continue;
            }
            $l = HariLibur::query()->create(['mulai' => $mulai, 'selesai' => $selesai, 'keterangan' => $keterangan]);
            $l->unit()->sync(Unit::query()->whereIn('kode', $unit)->pluck('id'));
        }
    }

    private function riwayat(): void
    {
        mt_srand(20261207);
        $sekarang = CarbonImmutable::instance(now());
        $hariIni = $sekarang->startOfDay();
        $dari = $hariIni->startOfWeek()->subWeeks(5);
        $kemarinLusa = $hariIni->subDays(2);
        $admin = User::query()->where('role', Role::Admin->value)->orderBy('id')->firstOrFail();
        $sdm = $this->pegawai(self::SDM);
        $penyetujuSmp = $this->pegawai(self::PENYETUJU_SMP);
        Storage::disk('local')->put(self::BUKTI, (string) base64_decode(self::PNG));

        $pegawai = User::query()->pegawai()->aktif()->where('wajib_presensi', true)->get();
        $jadwal = app(JadwalSesi::class)->untukBanyak($pegawai, $dari, $hariIni);
        $tahunan = JenisCuti::query()->where('kode', 'tahunan')->firstOrFail();
        $hitung = app(HitungHariCuti::class);

        // --- izin & cuti (dibuat dulu supaya presensi tidak dibuat di rentangnya)
        $nurHidayah = $this->pegawai(7);
        $cutiMulai = $hariIni->startOfWeek()->subWeeks(2)->addDays(2);   // Rabu dua minggu lalu
        $cutiSampai = $cutiMulai->addDays(2);
        $rincian = $hitung->rincian($nurHidayah, $tahunan, $cutiMulai, $cutiSampai);
        $this->izin($nurHidayah, JenisIzin::Cuti, $cutiMulai, $cutiSampai->addDay(), 'Acara keluarga di luar kota', StatusPengajuan::Disetujui, $penyetujuSmp, [
            'jenis_cuti_id' => $tahunan->id, 'jumlah_hari' => HitungHariCuti::total($rincian), 'rincian_hari' => $rincian, 'bukti_path' => null,
        ]);
        PenyesuaianKuotaCuti::query()->create([
            'user_id' => $nurHidayah->id, 'jenis_cuti_id' => $tahunan->id, 'periode' => PeriodeCuti::sekarang(),
            'jumlah' => 2, 'alasan' => 'Sisa cuti periode lalu dibawa (contoh)', 'dicatat_oleh' => $sdm->id,
        ]);

        $sakit = $hariIni->startOfWeek()->subWeek()->addDay();            // Selasa minggu lalu
        $this->izin($this->pegawai(12), JenisIzin::Sakit, $sakit, $sakit->addDay(), 'Demam, istirahat sesuai surat dokter', StatusPengajuan::Disetujui, $this->pegawai(11));

        // Dinas luar massal setengah hari (guru SD), satu surat tugas.
        $dinas = $hariIni->startOfWeek()->subWeek()->addDays(4);           // Jumat minggu lalu
        $kelompok = (string) Str::uuid();
        foreach ([2, 3] as $id) {
            $this->izin($this->pegawai($id), JenisIzin::DinasLuar, $dinas->setTime(6, 0), $dinas->setTime(12, 0), 'Pelatihan Kurikulum Merdeka tingkat kabupaten (ST/045/2026)',
                StatusPengajuan::Disetujui, $admin, ['kelompok' => $kelompok, 'dibuat_oleh' => $admin->id, 'catatan_proses' => 'Dinas luar massal (surat tugas)']);
        }

        // Ditolak → tetap alpa.
        $tolak = $hariIni->startOfWeek()->subWeek()->addDays(2);
        $this->izin($this->pegawai(9), JenisIzin::Izin, $tolak, $tolak->addDay(), 'Keperluan pribadi', StatusPengajuan::Ditolak, $penyetujuSmp,
            ['catatan_proses' => 'Diajukan setelah hari H tanpa keterangan jelas.']);

        // Menunggu persetujuan.
        $besok = $hariIni->addDay();
        $this->izin($this->pegawai(13), JenisIzin::Sakit, $besok, $besok->addDay(), 'Kontrol ke dokter gigi', StatusPengajuan::Diajukan, null);
        $agus = $this->pegawai(4);
        $cutiAgusMulai = $hariIni->startOfWeek()->addWeek();
        $rincianAgus = $hitung->rincian($agus, $tahunan, $cutiAgusMulai, $cutiAgusMulai->addDay());
        $this->izin($agus, JenisIzin::Cuti, $cutiAgusMulai, $cutiAgusMulai->addDays(2), 'Mengantar orang tua berobat', StatusPengajuan::Diajukan, null, [
            'jenis_cuti_id' => $tahunan->id, 'jumlah_hari' => HitungHariCuti::total($rincianAgus), 'rincian_hari' => $rincianAgus, 'bukti_path' => null,
        ]);

        $izin = IzinPegawai::query()->whereIn('status', [StatusPengajuan::Disetujui->value])->get()->groupBy('user_id');

        // --- presensi GPS
        $lupaPulang = [$this->pegawai(2)->id => $kemarinLusa->format('Y-m-d')];   // Nur Aini lupa presensi pulang
        $jumlah = 0;
        foreach ($pegawai as $u) {
            foreach ($jadwal[$u->id] ?? [] as $tanggal => $hari) {
                $tgl = CarbonImmutable::parse($tanggal);
                foreach ($hari->sesi as $sesi) {
                    [$buka, $tutup] = $sesi->jendela($tgl);
                    $diizinkan = $izin->get($u->id, collect())->contains(fn (IzinPegawai $i) => StatusKehadiran::beririsan($i, $buka, $tutup));
                    if ($diizinkan || ($sesi->jenis === JenisSesi::Pulang && ($lupaPulang[$u->id] ?? null) === $tanggal)) {
                        continue;
                    }
                    if (mt_rand(1, 100) <= 5) {
                        continue; // alpa
                    }

                    $waktu = $this->waktuPresensi($sesi, $buka, $tutup);
                    if ($waktu->greaterThan($sekarang)) {
                        continue;
                    }

                    $gedung = $sesi->gedung->first(fn (Gedung $g) => $g->bisaDipakai());
                    if ($gedung === null) {
                        continue;
                    }
                    [$lat, $lng] = $this->titikDi($gedung);

                    Presensi::query()->create([
                        'user_id' => $u->id,
                        'sesi_presensi_id' => $sesi->id,
                        'gedung_id' => $gedung->id,
                        'tanggal' => $tanggal,
                        'waktu' => $waktu,
                        'waktu_perangkat' => $waktu->subSeconds(mt_rand(0, 4)),
                        'latitude' => $lat,
                        'longitude' => $lng,
                        'akurasi' => mt_rand(4, 25),
                        'status' => match (true) {
                            $sesi->batas_tepat_waktu === null => Kehadiran::Hadir,
                            $sesi->tepatWaktu($waktu) => Kehadiran::TepatWaktu,
                            default => Kehadiran::Terlambat,
                        },
                        'user_agent' => 'Mozilla/5.0 (Linux; Android 14) Demo',
                    ]);
                    $jumlah++;
                }
            }
        }

        // --- koreksi langsung (penyetuju SMP, H+2) & pengajuan koreksi yang menunggu
        $yuni = $this->pegawai(10);
        $sesiYuni = collect($jadwal[$yuni->id][$kemarinLusa->format('Y-m-d')]->sesi ?? [])->first(fn (SesiPresensi $s) => $s->jenis === JenisSesi::Pulang);
        if ($sesiYuni !== null) {
            Presensi::query()->where(['user_id' => $yuni->id, 'sesi_presensi_id' => $sesiYuni->id])->whereDate('tanggal', $kemarinLusa)->delete();
            KoreksiKehadiran::query()->create([
                'user_id' => $yuni->id, 'sesi_presensi_id' => $sesiYuni->id, 'tanggal' => $kemarinLusa->format('Y-m-d'),
                'status' => Kehadiran::Hadir, 'jam' => '13:05:00', 'alasan' => 'HP mati, hadir sesuai daftar hadir manual', 'dicatat_oleh' => $penyetujuSmp->id,
            ]);
        }

        $nurAini = $this->pegawai(2);
        $sesiAini = collect($jadwal[$nurAini->id][$kemarinLusa->format('Y-m-d')]->sesi ?? [])->first(fn (SesiPresensi $s) => $s->jenis === JenisSesi::Pulang);
        if ($sesiAini !== null) {
            PengajuanKoreksi::query()->create([
                'user_id' => $nurAini->id, 'sesi_presensi_id' => $sesiAini->id, 'tanggal' => $kemarinLusa->format('Y-m-d'),
                'jam_klaim' => '12:05:00', 'alasan' => 'Lupa menekan presensi pulang setelah rapat', 'status' => StatusPengajuan::Diajukan,
            ]);
        }

        $this->command?->line("  Riwayat demo: {$jumlah} presensi GPS sejak {$dari->translatedFormat('j F Y')}.");

        $this->skenarioDeteksi($hariIni->startOfWeek()->subWeek());
    }

    /**
     * Bahan demo halaman Deteksi untuk minggu lalu (jalankan `php artisan presensi:deteksi-mingguan`
     * dengan ml-service hidup):
     *  - Rudi (staf SMP) memakai fake GPS: semua presensinya di titik yang persis sama;
     *  - Dewi presensi datang 25 detik setelah Nur Aini, ±0,5 m (titip absen), dua hari.
     */
    private function skenarioDeteksi(CarbonImmutable $senin): void
    {
        $minggu = [$senin->format('Y-m-d'), $senin->addDays(6)->format('Y-m-d')];

        $rudi = Presensi::query()->where('user_id', $this->pegawai(9)->id)->whereBetween('tanggal', $minggu)->orderBy('waktu')->get();
        $pertama = $rudi->first();
        if ($pertama !== null) {
            Presensi::query()->whereKey($rudi->modelKeys())->update(['latitude' => $pertama->latitude, 'longitude' => $pertama->longitude, 'akurasi' => 3]);
        }

        $nurAini = $this->pegawai(2);
        $dewi = $this->pegawai(3);
        $pasangan = 0;
        // Dua hari kerja pertama ketika keduanya presensi datang (hari sakit/cuti/libur dilewati).
        foreach (range(0, 4) as $hari) {
            if ($pasangan >= 2) {
                break;
            }
            $tanggal = $senin->addDays($hari);
            $a = Presensi::query()->where('user_id', $nurAini->id)->whereDate('tanggal', $tanggal)->whereHas('sesi', fn ($q) => $q->where('jenis', JenisSesi::Datang))->first();
            $b = Presensi::query()->where('user_id', $dewi->id)->whereDate('tanggal', $tanggal)->whereHas('sesi', fn ($q) => $q->where('jenis', JenisSesi::Datang))->first();
            if ($a === null || $b === null) {
                continue;
            }
            $b->forceFill([
                'waktu' => $a->waktu->addSeconds(25),
                'waktu_perangkat' => $a->waktu->addSeconds(24),
                'latitude' => $a->latitude + 0.0000045,
                'longitude' => $a->longitude,
                'status' => $a->status,
                'user_agent' => $a->user_agent,
            ])->save();
            $pasangan++;
        }

        $this->command?->line("  Skenario deteksi minggu {$senin->format('Y-m-d')}: fake GPS Rudi ({$rudi->count()} presensi), titip absen Nur Aini & Dewi ({$pasangan} hari).");
    }

    /**
     * @param  array<string, mixed>  $tambahan
     */
    private function izin(User $u, JenisIzin $jenis, CarbonImmutable $mulai, CarbonImmutable $selesai, string $alasan, StatusPengajuan $status, ?User $pemroses, array $tambahan = []): void
    {
        IzinPegawai::query()->create([
            'user_id' => $u->id,
            'jenis' => $jenis,
            'mulai' => $mulai,
            'selesai' => $selesai,
            'alasan' => $alasan,
            'bukti_path' => self::BUKTI,
            'status' => $status,
            'diproses_oleh' => $status->selesai() ? $pemroses?->id : null,
            'diproses_at' => $status->selesai() ? $mulai->subDay()->setTime(9, 30) : null,
            ...$tambahan,
        ]);
    }

    /** Datang: sebagian besar sebelum batas, sebagian terlambat; pulang: dalam satu setengah jam pertama. */
    private function waktuPresensi(SesiPresensi $sesi, CarbonImmutable $buka, CarbonImmutable $tutup): CarbonImmutable
    {
        if ($sesi->jenis === JenisSesi::Datang && $sesi->batas_tepat_waktu !== null) {
            $batas = $sesi->batasPada($buka) ?? $buka;
            $menit = mt_rand(1, 100) <= 12
                ? (int) $buka->diffInMinutes($batas) + mt_rand(1, 25)
                : mt_rand(5, max(6, (int) $buka->diffInMinutes($batas)));
        } else {
            $menit = mt_rand(0, 90);
        }

        $waktu = $buka->addMinutes($menit)->addSeconds(mt_rand(0, 59));

        return $waktu->lessThan($tutup) ? $waktu : $tutup->subMinutes(2);
    }

    /** @return array{0: float, 1: float} titik acak dekat tengah poligon gedung */
    private function titikDi(Gedung $g): array
    {
        $titik = $g->poligon ?? [];
        $lat = array_sum(array_column($titik, 0)) / max(1, count($titik));
        $lng = array_sum(array_column($titik, 1)) / max(1, count($titik));

        return [round($lat + mt_rand(-50, 50) / 1_000_000, 7), round($lng + mt_rand(-50, 50) / 1_000_000, 7)];
    }
}
