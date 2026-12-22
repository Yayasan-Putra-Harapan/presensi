<?php

namespace App\Services\Presensi;

use App\Enums\JenisSesi;
use App\Enums\KeadaanSesi;
use App\Enums\Kehadiran;
use App\Exceptions\AksiDitolak;
use App\Models\Gedung;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Models\User;
use App\Services\Akses\CakupanPetugas;
use App\Services\Kepegawaian\RiwayatUnit;
use App\Support\Hasil;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Presensi mandiri guru & karyawan (PLAN 4.4): mencatat presensi GPS, kartu Datang/Pulang hari ini, dan
 * riwayat bulanan. Semua keputusan memakai jam SERVER; posisi di peta browser hanya untuk tampilan.
 * Presensi tidak memanggil Master Data, jadi tetap jalan saat MDM mati.
 */
final class LayananPresensi
{
    public function __construct(
        private readonly JadwalSesi $jadwal,
        private readonly StatusKehadiran $status,
        private readonly RiwayatUnit $riwayat,
    ) {}

    /**
     * Catat presensi GPS. Urutan pemeriksaan mengikuti PLAN 4.4; yang gagal tidak disimpan.
     *
     * @param  array<string, mixed>  $data  hasil PresensiRequest
     * @return Hasil<Presensi>
     *
     * @throws AksiDitolak
     */
    public function catat(User $pengguna, array $data, ?string $userAgent = null): Hasil
    {
        $sekarang = now();
        $sesi = SesiPresensi::query()->with(['unit:id,kode,nama', 'gedung'])->findOrFail((int) $data['sesi_presensi_id']);
        $lat = (float) $data['latitude'];
        $lng = (float) $data['longitude'];
        $akurasi = isset($data['akurasi']) && is_numeric($data['akurasi']) ? (float) $data['akurasi'] : null;

        if (! $pengguna->wajibPresensi()) {
            throw AksiDitolak::terlarang('Akun Anda tidak wajib presensi.');
        }

        // 1–2. Sesi untuk kategori & unit saya, berlaku hari ini, bukan hari libur unit saya.
        $hari = $this->jadwal->hariUntuk($pengguna, $sekarang);
        if ($hari === null || ! $hari->sesi->contains('id', $sesi->id)) {
            throw $this->alasanTidakWajib($pengguna, $sesi, $sekarang);
        }

        // 3. Jendela waktu (jam server).
        $keadaan = $sesi->keadaan($sekarang);
        if ($keadaan !== KeadaanSesi::Dibuka) {
            throw new AksiDitolak(
                "Presensi {$sesi->nama} hanya dibuka pukul {$sesi->labelJam()}."
                .($keadaan === KeadaanSesi::Ditutup ? ' Sesi hari ini sudah ditutup.' : ''),
                422,
            );
        }

        // 4. Belum presensi sesi ini hari ini (dijaga juga oleh UNIQUE index).
        $ada = Presensi::query()
            ->where('user_id', $pengguna->id)
            ->where('sesi_presensi_id', $sesi->id)
            ->whereDate('tanggal', $sekarang->format('Y-m-d'))
            ->first();
        if ($ada !== null) {
            throw new AksiDitolak("Anda sudah presensi {$sesi->nama} hari ini pukul {$ada->waktu->format('H.i')}.", 409);
        }

        // 5. Akurasi GPS (opsional, PRESENSI_AKURASI_MAKS_METER).
        $maks = config('presensi.akurasi_maks_meter');
        if (is_numeric($maks) && $akurasi !== null && $akurasi > (float) $maks) {
            throw new AksiDitolak(
                'Akurasi GPS ±'.(int) round($akurasi).' m terlalu rendah (maksimal ±'.(int) $maks.' m). Pindah ke area terbuka lalu coba lagi.',
                422,
            );
        }

        // 6. Di dalam salah satu lokasi sah (ray casting), atau dalam toleransi meter dari batasnya.
        $area = self::areaSah($sesi);
        if ($area === []) {
            throw new AksiDitolak("Lokasi sah untuk {$sesi->nama} belum diatur atau area gedungnya belum digambar di Master Data. Hubungi admin.", 409);
        }
        $gedung = $this->gedungYangMemuat($area, $lat, $lng);
        if ($gedung === null) {
            throw new AksiDitolak($this->pesanDiLuarArea($area, $lat, $lng), 422);
        }

        // 7. Simpan dengan status dari jam server.
        $status = match (true) {
            $sesi->batas_tepat_waktu === null => Kehadiran::Hadir,
            $sesi->tepatWaktu($sekarang) => Kehadiran::TepatWaktu,
            default => Kehadiran::Terlambat,
        };

        try {
            $presensi = Presensi::query()->create([
                'user_id' => $pengguna->id,
                'sesi_presensi_id' => $sesi->id,
                'gedung_id' => $gedung->id,
                'tanggal' => $sekarang->format('Y-m-d'),
                'waktu' => $sekarang,
                'waktu_perangkat' => $this->waktuPerangkat($data['waktu_perangkat'] ?? null, $sekarang),
                'latitude' => $lat,
                'longitude' => $lng,
                'akurasi' => $akurasi,
                'status' => $status,
                'user_agent' => $userAgent === null ? null : Str::limit($userAgent, 497),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Dua permintaan bersamaan (double-tap) yang sama-sama lolos cek 4.
            throw new AksiDitolak("Anda sudah presensi {$sesi->nama} hari ini.", 409);
        }

        $label = $status->label();
        if ($status === Kehadiran::Terlambat) {
            $label .= ' '.$sesi->menitTerlambat($sekarang).' menit';
        }

        return new Hasil(
            "Presensi {$sesi->jenis->label()} tercatat pukul {$presensi->waktu->format('H.i')} · {$label}.",
            $presensi->setRelation('sesi', $sesi)->setRelation('gedung', $gedung),
        );
    }

    /**
     * Keadaan presensi hari ini: kartu Datang/Pulang (halaman presensi, dasbor, API), atau alasan tidak
     * ada kartu (libur, belum masuk kerja, tidak ada jam kerja).
     *
     * @return array{tanggal: string, label: string, unit: array{id: int, kode: string, nama: string}|null, libur: string|null, catatan: string|null, kartu: list<array<string, mixed>>}
     */
    public function hariIni(User $pengguna, ?CarbonInterface $sekarang = null): array
    {
        $sekarang = CarbonImmutable::instance($sekarang ?? now());
        $riwayat = $this->riwayat->pada($pengguna, $sekarang);
        $unit = $riwayat?->unit;
        $kartu = [];

        foreach ($this->status->rentang($pengguna, $sekarang, $sekarang, $sekarang) as $c) {
            $s = $c->sesi;
            $keadaan = $s->keadaan($sekarang);
            $area = self::areaSah($s);
            $p = $c->presensi;

            $kartu[] = [
                'id' => $s->id,
                'nama' => $s->nama,
                'jenis' => $s->jenis->value,
                'jenis_label' => $s->jenis->label(),
                'keterangan' => $s->keterangan,
                'jam_mulai' => SesiPresensi::jamPendek($s->jam_mulai),
                'jam_selesai' => SesiPresensi::jamPendek($s->jam_selesai),
                'batas_tepat_waktu' => SesiPresensi::jamPendek($s->batas_tepat_waktu),
                'lokasi' => $s->gedung->pluck('nama')->values()->all(),
                'area' => array_map(fn (Gedung $g) => ['id' => $g->id, 'nama' => $g->nama, 'poligon' => $g->poligon], $area),
                'keadaan' => $keadaan->value,
                'keadaan_label' => $keadaan->label(),
                'status' => $c->status->value,
                'status_label' => $c->status->label(),
                'menit_terlambat' => $c->menitTerlambat,
                'berizin' => $c->berizin,
                'manual' => $c->koreksi !== null,
                'presensi' => $p === null ? null : [
                    'id' => $p->id,
                    'waktu' => $p->waktu->toIso8601String(),
                    'status' => $p->status->value,
                    'status_label' => $p->status->label(),
                    'gedung' => $p->gedung?->nama,
                    'akurasi' => $p->akurasi,
                ],
                'izin' => $c->izin === null ? null : [
                    'id' => $c->izin->id,
                    'jenis' => $c->izin->jenis->value,
                    'jenis_label' => $c->izin->jenisCuti->nama ?? $c->izin->jenis->label(),
                    'status' => $c->izin->status->value,
                    'status_label' => $c->izin->status->label(),
                    'rentang' => $c->izin->labelRentang(),
                ],
                'menunggu_izin' => $c->menungguIzin,
                // Pegawai yang sudah izin (mis. izin datang terlambat) tetap boleh presensi bila ternyata hadir.
                'bisa_presensi' => $keadaan === KeadaanSesi::Dibuka && $p === null && $c->koreksi === null && $area !== [],
                'tanpa_area' => $area === [],
            ];
        }

        $libur = $kartu === [] ? $this->jadwal->liburPengguna($pengguna, $sekarang) : null;

        return [
            'tanggal' => $sekarang->format('Y-m-d'),
            'label' => $sekarang->translatedFormat('l, j F Y'),
            'unit' => $unit === null ? null : ['id' => $unit->id, 'kode' => $unit->kode, 'nama' => $unit->nama],
            'libur' => $libur,
            'catatan' => $kartu === [] && $libur === null ? $this->catatanTanpaSesi($pengguna, $sekarang, $riwayat !== null) : null,
            'kartu' => $kartu,
        ];
    }

    /**
     * Riwayat satu bulan ('Y-m'; bawaan bulan ini), dari tanggal 1 sampai hari ini. Satu baris per
     * tanggal berisi sesi Datang dan Pulang.
     *
     * @return array{bulan: string, label: string, sebelumnya: string|null, berikutnya: string|null, hari: list<array<string, mixed>>, ringkasan: array<string, mixed>}
     */
    public function riwayat(User $pengguna, ?string $bulan = null, ?CarbonInterface $sekarang = null): array
    {
        $sekarang = CarbonImmutable::instance($sekarang ?? now());
        $bulanIni = $sekarang->startOfMonth()->startOfDay();
        $terjauh = $bulanIni->subMonths(max(0, (int) config('presensi.riwayat_maks_bulan', 12) - 1));

        $awal = is_string($bulan) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan) === 1
            ? CarbonImmutable::createFromFormat('!Y-m', $bulan, $sekarang->getTimezone())
            : $bulanIni;
        if (! $awal instanceof CarbonImmutable || $awal->greaterThan($bulanIni)) {
            $awal = $bulanIni;
        }
        if ($awal->lessThan($terjauh)) {
            $awal = $terjauh;
        }
        $akhir = $awal->endOfMonth()->lessThan($sekarang) ? $awal->endOfMonth() : $sekarang;

        $catatan = $this->status->rentang($pengguna, $awal, $akhir, $sekarang);
        $batasKoreksi = CakupanPetugas::batasTanggal($sekarang)->format('Y-m-d');

        /** @var array<string, array<string, array<string, mixed>>> $perTanggal */
        $perTanggal = [];
        foreach ($catatan as $c) {
            $perTanggal[$c->tanggal][$c->sesi->jenis->value] = [
                ...self::sel($c),
                'bisa_ajukan_koreksi' => $c->status === Kehadiran::Alpa && $c->pengajuanKoreksi === null
                    && ! $c->menungguIzin && $c->tanggal >= $batasKoreksi,
            ];
        }
        krsort($perTanggal);

        $hari = [];
        foreach ($perTanggal as $tanggal => $sesi) {
            $hari[] = [
                'tanggal' => $tanggal,
                'label' => CarbonImmutable::parse($tanggal)->translatedFormat('D, j M'),
                'datang' => $sesi[JenisSesi::Datang->value] ?? null,
                'pulang' => $sesi[JenisSesi::Pulang->value] ?? null,
            ];
        }

        $sebelumnya = $awal->subMonth();
        $berikutnya = $awal->addMonth();

        return [
            'bulan' => $awal->format('Y-m'),
            'label' => $awal->translatedFormat('F Y'),
            'sebelumnya' => $sebelumnya->greaterThanOrEqualTo($terjauh) ? $sebelumnya->format('Y-m') : null,
            'berikutnya' => $berikutnya->lessThanOrEqualTo($bulanIni) ? $berikutnya->format('Y-m') : null,
            'hari' => $hari,
            'ringkasan' => StatusKehadiran::ringkas($catatan),
        ];
    }

    /**
     * Isi satu sel (pegawai, sesi, tanggal) untuk riwayat, pantau, dan rekap.
     *
     * @return array<string, mixed>
     */
    public static function sel(CatatanKehadiran $c): array
    {
        return [
            'sesi_id' => $c->sesi->id,
            'sesi' => $c->sesi->nama,
            'jendela' => $c->sesi->labelJam(),
            'status' => $c->status->value,
            'status_label' => $c->status->label(),
            'jam' => $c->jam(),
            'menit_terlambat' => $c->menitTerlambat,
            'berizin' => $c->berizin,
            'sumber' => $c->sumber(),
            'manual' => $c->koreksi !== null,
            'alasan_koreksi' => $c->koreksi?->alasan,
            'dikoreksi_oleh' => $c->koreksi?->pencatat->name ?? null,
            'izin' => $c->izin === null ? null : ($c->izin->jenisCuti->nama ?? $c->izin->jenis->label()),
            'izin_id' => $c->izin?->id,
            'menunggu_izin' => $c->menungguIzin,
            'menunggu_koreksi' => $c->pengajuanKoreksi !== null,
            'gedung' => $c->presensi?->gedung?->nama,
            'akurasi' => $c->presensi?->akurasi,
        ];
    }

    /**
     * Gedung aktif berpoligon yang sah untuk sesi itu (butuh relasi `gedung`).
     *
     * @return list<Gedung>
     */
    public static function areaSah(SesiPresensi $sesi): array
    {
        $hasil = [];
        foreach ($sesi->gedung as $g) {
            if ($g->bisaDipakai()) {
                $hasil[] = $g;
            }
        }

        return $hasil;
    }

    /**
     * Gedung yang memuat titik itu; bila tidak ada, gedung terdekat yang masih dalam toleransi
     * (PRESENSI_TOLERANSI_METER, bawaan 0 = tanpa toleransi).
     *
     * @param  list<Gedung>  $area
     */
    private function gedungYangMemuat(array $area, float $lat, float $lng): ?Gedung
    {
        foreach ($area as $g) {
            if (Geo::titikDalamPoligon($lat, $lng, $g->poligon ?? [])) {
                return $g;
            }
        }

        $toleransi = (float) config('presensi.toleransi_meter', 0);
        if ($toleransi <= 0) {
            return null;
        }

        [$terdekat, $jarak] = $this->terdekat($area, $lat, $lng);

        return $jarak <= $toleransi ? $terdekat : null;
    }

    /**
     * @param  list<Gedung>  $area
     * @return array{0: Gedung|null, 1: float}
     */
    private function terdekat(array $area, float $lat, float $lng): array
    {
        $terdekat = null;
        $jarak = INF;
        foreach ($area as $g) {
            $j = Geo::jarakKePoligon($lat, $lng, $g->poligon ?? []);
            if ($j < $jarak) {
                [$terdekat, $jarak] = [$g, $j];
            }
        }

        return [$terdekat, $jarak];
    }

    /** @param  list<Gedung>  $area */
    private function pesanDiLuarArea(array $area, float $lat, float $lng): string
    {
        [$terdekat, $jarak] = $this->terdekat($area, $lat, $lng);

        $nama = implode(' / ', array_map(fn (Gedung $g) => $g->nama, $area));
        $perkiraan = $terdekat !== null && is_finite($jarak)
            ? " Posisi Anda sekitar {$this->bulatkanJarak($jarak)} dari batas {$terdekat->nama}."
            : '';

        return "Anda berada di luar area presensi ({$nama}).{$perkiraan} Pastikan GPS aktif dan Anda sudah berada di lokasi.";
    }

    private function bulatkanJarak(float $meter): string
    {
        return $meter >= 1000 ? number_format($meter / 1000, 1, ',', '.').' km' : max(1, (int) round($meter)).' m';
    }

    /** Pesan paling spesifik mengapa sesi itu tidak wajib bagi pegawai hari ini. */
    private function alasanTidakWajib(User $pengguna, SesiPresensi $sesi, CarbonImmutable $sekarang): AksiDitolak
    {
        $r = $this->riwayat->pada($pengguna, $sekarang);
        if ($r === null) {
            return AksiDitolak::terlarang('Anda belum tercatat di unit mana pun hari ini, jadi belum wajib presensi. Hubungi admin.');
        }

        if (! $sesi->is_active || ! $sesi->untukUnit($r->unit_id) || ! $sesi->untukKategori($r->kategori)) {
            return AksiDitolak::terlarang("Sesi {$sesi->nama} bukan untuk Anda.");
        }

        $libur = $this->jadwal->liburPengguna($pengguna, $sekarang);
        if ($libur !== null) {
            return new AksiDitolak("Hari ini libur ({$libur}).", 422);
        }

        if (! $sesi->berlakuPada($sekarang)) {
            return new AksiDitolak("Tidak ada sesi {$sesi->nama} hari ini ({$sesi->labelHari()}).", 422);
        }

        return new AksiDitolak($this->catatanTanpaSesi($pengguna, $sekarang, true), 422);
    }

    /** Penjelasan saat tidak ada sesi wajib (dan bukan hari libur). */
    private function catatanTanpaSesi(User $pengguna, CarbonImmutable $sekarang, bool $punyaUnit): string
    {
        $hari = $sekarang->format('Y-m-d');
        $mulai = config('presensi.mulai');

        return match (true) {
            ! $pengguna->wajibPresensi() => 'Akun Anda tidak wajib presensi.',
            is_string($mulai) && $mulai !== '' && $hari < $mulai => 'Presensi mulai dipakai '.CarbonImmutable::parse($mulai)->translatedFormat('j F Y').'.',
            $pengguna->tanggal_masuk !== null && $hari < $pengguna->tanggal_masuk->format('Y-m-d') => 'Anda wajib presensi sejak tanggal masuk kerja, '.$pengguna->tanggal_masuk->translatedFormat('j F Y').'.',
            ! $punyaUnit => 'Anda belum tercatat di unit mana pun hari ini. Hubungi admin.',
            default => 'Tidak ada jam kerja untuk Anda hari ini.',
        };
    }

    private function waktuPerangkat(mixed $nilai, CarbonInterface $sekarang): ?CarbonImmutable
    {
        if (! is_string($nilai) || $nilai === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($nilai)->setTimezone($sekarang->getTimezone());
        } catch (\Throwable) {
            return null;
        }
    }
}
