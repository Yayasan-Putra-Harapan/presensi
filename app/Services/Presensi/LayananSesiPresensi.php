<?php

namespace App\Services\Presensi;

use App\Enums\JenisSesi;
use App\Enums\KategoriPegawai;
use App\Exceptions\AksiDitolak;
use App\Models\Gedung;
use App\Models\KoreksiKehadiran;
use App\Models\Presensi;
use App\Models\SesiPresensi;
use App\Models\Unit;
use App\Support\Hari;
use App\Support\Hasil;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kelola jam kerja (Pengaturan → Jam Kerja), PLAN 5.1. Admin & sdm.
 *
 * Bentrok: dua sesi aktif bentrok bila kategori beririsan, unit beririsan, ada hari yang sama, dan masa
 * berlakunya beririsan, LALU jenisnya sama (satu pegawai paling banyak satu `datang` dan satu `pulang`
 * per tanggal) atau jamnya beririsan. "Datang SD" dan "Datang SMP" pada jam yang sama tidak bentrok.
 *
 * Sesi yang sudah dipakai presensi tidak boleh diubah aturannya (jam, hari, unit, kategori), supaya
 * rekap lama tidak berubah diam-diam (R3). Gunakan "Ganti jam mulai tanggal …" (ganti()), yang menutup
 * sesi lama dengan berlaku_sampai dan membuat sesi baru.
 */
final class LayananSesiPresensi
{
    /** Kolom yang menentukan siapa wajib kapan dan statusnya. */
    private const KOLOM_ATURAN = ['jenis', 'kategori', 'hari', 'jam_mulai', 'jam_selesai', 'batas_tepat_waktu'];

    /** @return Collection<int, SesiPresensi> */
    public function daftar(): Collection
    {
        return SesiPresensi::query()
            ->with(['unit:id,kode,nama', 'gedung:id,kode,nama,unit_id,poligon,is_active'])
            ->withCount('presensi')
            ->orderByDesc('is_active')
            ->orderBy('jenis')
            ->urutJam()
            ->get();
    }

    /**
     * Pilihan lokasi sah: semua gedung beserta unitnya dan tanda punya area. Gedung tanpa area atau
     * nonaktif ditampilkan tetapi tidak bisa dipilih (G16).
     *
     * @return list<array{value: string, label: string, kode: string, unit_id: int|null, unit: string|null, punya_area: bool, is_active: bool, bisa_dipakai: bool}>
     */
    public function opsiGedung(): array
    {
        $hasil = [];
        foreach (Gedung::query()->with('unit:id,kode')->orderBy('unit_id')->orderBy('nama')->get() as $g) {
            $hasil[] = [
                'value' => (string) $g->id,
                'label' => $g->nama,
                'kode' => $g->kode,
                'unit_id' => $g->unit_id,
                'unit' => $g->unit?->kode,
                'punya_area' => $g->punyaArea(),
                'is_active' => $g->is_active,
                'bisa_dipakai' => $g->bisaDipakai(),
            ];
        }

        return $hasil;
    }

    /**
     * Lokasi sah bawaan untuk unit-unit itu: gedung milik unit itu yang aktif & sudah punya area di MDM.
     *
     * @param  list<int>  $unitId
     * @return list<int>
     */
    public function gedungBawaan(array $unitId): array
    {
        return array_values(Gedung::query()
            ->whereIn('unit_id', $unitId)
            ->where('is_active', true)
            ->get()
            ->filter(fn (Gedung $g) => $g->punyaArea())
            ->map(fn (Gedung $g) => $g->id)
            ->all());
    }

    /**
     * @param  array<string, mixed>  $data  hasil SesiPresensiRequest
     * @return Hasil<SesiPresensi>
     */
    public function simpan(array $data): Hasil
    {
        $nilai = $this->normalisasi($data);
        $unit = $this->idUnit($data);
        $gedung = $this->idGedung($data, $unit, []);
        $this->pastikanTidakBentrok($nilai, $unit);

        $sesi = DB::transaction(function () use ($nilai, $unit, $gedung) {
            $sesi = SesiPresensi::query()->create($nilai);
            $sesi->unit()->sync($unit);
            $sesi->gedung()->sync($gedung);

            return $sesi;
        });

        return new Hasil("Jam kerja {$sesi->nama} ditambahkan.", $sesi->load(['unit', 'gedung']));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Hasil<SesiPresensi>
     */
    public function perbarui(SesiPresensi $sesi, array $data): Hasil
    {
        $sesi->loadMissing(['unit', 'gedung']);
        $nilai = $this->normalisasi($data);
        $unit = $this->idUnit($data);
        $gedung = $this->idGedung($data, $unit, $sesi->gedung->modelKeys());

        if ($this->sudahDipakai($sesi) && $this->aturanBerubah($sesi, $nilai, $unit)) {
            throw ValidationException::withMessages([
                'jam_mulai' => "Jam kerja {$sesi->nama} sudah dipakai presensi, jadi jam, hari, unit, dan kategorinya tidak bisa diubah "
                    .'supaya rekap lama tetap benar. Pakai "Ganti mulai tanggal…" untuk membuat jam kerja baru.',
            ]);
        }
        $this->pastikanMasaBerlakuMencakupPresensi($sesi, $nilai);
        $this->pastikanTidakBentrok($nilai, $unit, $sesi->id);

        DB::transaction(function () use ($sesi, $nilai, $unit, $gedung) {
            $sesi->update($nilai);
            $sesi->unit()->sync($unit);
            $sesi->gedung()->sync($gedung);
        });

        return new Hasil("Jam kerja {$sesi->nama} diperbarui.", $sesi->load(['unit', 'gedung']));
    }

    /**
     * Ganti jam kerja mulai tanggal tertentu (R3): sesi lama berakhir sehari sebelumnya, sesi baru
     * dibuat dengan data baru dan berlaku_mulai = tanggal itu.
     *
     * @param  array<string, mixed>  $data  hasil SesiPresensiRequest dengan berlaku_mulai wajib
     * @return Hasil<SesiPresensi>
     */
    public function ganti(SesiPresensi $lama, array $data): Hasil
    {
        $nilai = $this->normalisasi($data);
        $mulai = CarbonImmutable::parse((string) $nilai['berlaku_mulai']);
        $unit = $this->idUnit($data);
        $gedung = $this->idGedung($data, $unit, $lama->gedung()->pluck('gedung.id')->all());

        if ($lama->berlaku_mulai !== null && $mulai->lessThanOrEqualTo($lama->berlaku_mulai)) {
            throw ValidationException::withMessages(['berlaku_mulai' => 'Tanggal mulai harus setelah jam kerja lama mulai berlaku ('.$lama->berlaku_mulai->translatedFormat('j F Y').').']);
        }
        if ($lama->berlaku_sampai !== null && $mulai->greaterThan($lama->berlaku_sampai->addDay())) {
            throw ValidationException::withMessages(['berlaku_mulai' => 'Jam kerja lama sudah berakhir '.$lama->berlaku_sampai->translatedFormat('j F Y').'. Tambahkan jam kerja baru saja.']);
        }
        $adaSetelah = Presensi::query()->where('sesi_presensi_id', $lama->id)->whereDate('tanggal', '>=', $mulai->format('Y-m-d'))->exists();
        if ($adaSetelah) {
            throw ValidationException::withMessages(['berlaku_mulai' => 'Sudah ada presensi dengan jam kerja lama sejak tanggal itu. Pilih tanggal setelah presensi terakhir.']);
        }

        $sampaiLama = $mulai->subDay()->format('Y-m-d');
        $this->pastikanTidakBentrok($nilai, $unit, $lama->id);

        $baru = DB::transaction(function () use ($lama, $sampaiLama, $nilai, $unit, $gedung) {
            $lama->update(['berlaku_sampai' => $sampaiLama]);
            $baru = SesiPresensi::query()->create($nilai);
            $baru->unit()->sync($unit);
            $baru->gedung()->sync($gedung);

            return $baru;
        });

        return new Hasil(
            "Jam kerja {$baru->nama} yang baru berlaku mulai {$mulai->translatedFormat('j F Y')}; jam lama berlaku sampai ".CarbonImmutable::parse($sampaiLama)->translatedFormat('j F Y').'.',
            $baru->load(['unit', 'gedung']),
        );
    }

    /** @return Hasil<null> */
    public function hapus(SesiPresensi $sesi): Hasil
    {
        // Riwayat & rekap merujuk sesi ini; cukup dinonaktifkan/diakhiri supaya tidak hilang.
        if ($this->sudahDipakai($sesi)) {
            throw new AksiDitolak("Jam kerja {$sesi->nama} sudah dipakai presensi atau koreksi. Isi \"berlaku sampai\" (atau nonaktifkan) supaya rekap lama tetap ada.");
        }

        $sesi->delete();

        return new Hasil("Jam kerja {$sesi->nama} dihapus.");
    }

    public function sudahDipakai(SesiPresensi $sesi): bool
    {
        return Presensi::query()->where('sesi_presensi_id', $sesi->id)->exists()
            || KoreksiKehadiran::query()->where('sesi_presensi_id', $sesi->id)->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{nama: string, jenis: string, kategori: list<string>, hari: list<int>, jam_mulai: string, jam_selesai: string, batas_tepat_waktu: string|null, berlaku_mulai: string|null, berlaku_sampai: string|null, keterangan: string|null, is_active: bool}
     */
    private function normalisasi(array $data): array
    {
        /** @var array<mixed> $hari */
        $hari = $data['hari'];
        /** @var array<mixed> $kategori */
        $kategori = $data['kategori'];

        $batas = $data['batas_tepat_waktu'] ?? null;
        $keterangan = $data['keterangan'] ?? null;
        $tanggal = fn (string $k) => isset($data[$k]) && is_string($data[$k]) && $data[$k] !== '' ? CarbonImmutable::parse($data[$k])->format('Y-m-d') : null;

        $urutKategori = array_values(array_filter(KategoriPegawai::values(), fn ($k) => in_array($k, $kategori, true)));

        return [
            'nama' => trim((string) $data['nama']),
            'jenis' => JenisSesi::from((string) $data['jenis'])->value,
            'kategori' => $urutKategori,
            'hari' => Hari::normalisasi($hari),
            'jam_mulai' => self::jamPenuh((string) $data['jam_mulai']),
            'jam_selesai' => self::jamPenuh((string) $data['jam_selesai']),
            'batas_tepat_waktu' => is_string($batas) && $batas !== '' ? self::jamPenuh($batas) : null,
            'berlaku_mulai' => $tanggal('berlaku_mulai'),
            'berlaku_sampai' => $tanggal('berlaku_sampai'),
            'keterangan' => is_string($keterangan) && trim($keterangan) !== '' ? trim($keterangan) : null,
            'is_active' => (bool) $data['is_active'],
        ];
    }

    /** "06:15" → "06:15:00" (sama dengan bentuk kolom TIME saat dibaca). */
    private static function jamPenuh(string $jam): string
    {
        return strlen($jam) === 5 ? "{$jam}:00" : $jam;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    private function idUnit(array $data): array
    {
        /** @var array<mixed> $id */
        $id = $data['unit_ids'];

        return array_values(array_unique(array_map('intval', $id)));
    }

    /**
     * Lokasi sah: pilihan admin, atau bawaan (gedung unit yang punya area) bila dikosongkan. Gedung yang
     * baru dipilih harus aktif & punya area; gedung lama yang kehilangan area boleh tetap tercantum
     * (diabaikan saat presensi).
     *
     * @param  array<string, mixed>  $data
     * @param  list<int>  $unit
     * @param  array<int, mixed>  $sebelumnya
     * @return list<int>
     *
     * @throws ValidationException
     */
    private function idGedung(array $data, array $unit, array $sebelumnya): array
    {
        /** @var array<mixed> $dipilih */
        $dipilih = $data['gedung_ids'] ?? [];
        $id = array_values(array_unique(array_map('intval', $dipilih)));

        if ($id === []) {
            $id = $this->gedungBawaan($unit);
            if ($id === []) {
                $kode = Unit::query()->whereKey($unit)->pluck('kode')->implode(', ');
                throw ValidationException::withMessages([
                    'gedung_ids' => "Unit {$kode} belum punya gedung dengan area di Master Data. Pilih gedung lain sebagai lokasi sah, atau minta admin MDM menggambar areanya.",
                ]);
            }

            return $id;
        }

        $sebelumnya = array_map('intval', $sebelumnya);
        $tidakBisa = Gedung::query()->whereKey(array_diff($id, $sebelumnya))->get()->reject(fn (Gedung $g) => $g->bisaDipakai());
        if ($tidakBisa->isNotEmpty()) {
            throw ValidationException::withMessages([
                'gedung_ids' => 'Gedung '.$tidakBisa->pluck('nama')->implode(', ').' belum punya area di Master Data atau nonaktif, jadi tidak bisa dipilih sebagai lokasi sah.',
            ]);
        }

        return $id;
    }

    /**
     * @param  array{jenis: string, kategori: list<string>, hari: list<int>, jam_mulai: string, jam_selesai: string, batas_tepat_waktu: string|null}  $nilai
     * @param  list<int>  $unit
     */
    private function aturanBerubah(SesiPresensi $sesi, array $nilai, array $unit): bool
    {
        foreach (self::KOLOM_ATURAN as $k) {
            $lama = match ($k) {
                'jenis' => $sesi->jenis->value,
                'hari' => array_map('intval', $sesi->hari),
                default => $sesi->{$k},
            };
            if ($lama != $nilai[$k]) {
                return true;
            }
        }

        $unitLama = $sesi->unit->modelKeys();
        sort($unitLama);
        sort($unit);

        return $unitLama !== $unit;
    }

    /**
     * Masa berlaku baru tidak boleh membuang tanggal yang sudah punya presensi.
     *
     * @param  array{berlaku_mulai: string|null, berlaku_sampai: string|null}  $nilai
     */
    private function pastikanMasaBerlakuMencakupPresensi(SesiPresensi $sesi, array $nilai): void
    {
        $rentang = Presensi::query()->where('sesi_presensi_id', $sesi->id)->selectRaw('MIN(tanggal) AS awal, MAX(tanggal) AS akhir')->first();
        $awal = $rentang?->getAttribute('awal');
        $akhir = $rentang?->getAttribute('akhir');
        if ($awal === null || $akhir === null) {
            return;
        }

        $awal = substr((string) $awal, 0, 10);
        $akhir = substr((string) $akhir, 0, 10);

        if ($nilai['berlaku_mulai'] !== null && $nilai['berlaku_mulai'] > $awal) {
            throw ValidationException::withMessages(['berlaku_mulai' => 'Sudah ada presensi sejak '.CarbonImmutable::parse($awal)->translatedFormat('j F Y').'. Tanggal mulai berlaku tidak boleh setelahnya.']);
        }
        if ($nilai['berlaku_sampai'] !== null && $nilai['berlaku_sampai'] < $akhir) {
            throw ValidationException::withMessages(['berlaku_sampai' => 'Sudah ada presensi sampai '.CarbonImmutable::parse($akhir)->translatedFormat('j F Y').'. Tanggal berakhir tidak boleh sebelumnya.']);
        }
    }

    /**
     * @param  array{nama: string, jenis: string, kategori: list<string>, hari: list<int>, jam_mulai: string, jam_selesai: string, berlaku_mulai: string|null, berlaku_sampai: string|null, is_active: bool}  $nilai
     * @param  list<int>  $unit
     *
     * @throws ValidationException
     */
    private function pastikanTidakBentrok(array $nilai, array $unit, ?int $kecuali = null): void
    {
        if (! $nilai['is_active']) {
            return;
        }

        $calon = SesiPresensi::query()
            ->aktif()
            ->with('unit:id,kode')
            ->when($kecuali !== null, fn ($q) => $q->whereKeyNot($kecuali))
            ->whereHas('unit', fn ($q) => $q->whereKey($unit))
            // Masa berlaku beririsan: mulai A ≤ sampai B dan mulai B ≤ sampai A (NULL = tak terbatas).
            ->when($nilai['berlaku_sampai'] !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('berlaku_mulai')->orWhereDate('berlaku_mulai', '<=', $nilai['berlaku_sampai'])))
            ->when($nilai['berlaku_mulai'] !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('berlaku_sampai')->orWhereDate('berlaku_sampai', '>=', $nilai['berlaku_mulai'])))
            ->urutJam()
            ->get();

        foreach ($calon as $lain) {
            $hariSama = array_values(array_intersect($nilai['hari'], array_map('intval', $lain->hari)));
            $kategoriSama = array_intersect($nilai['kategori'], $lain->kategori) !== [];
            if ($hariSama === [] || ! $kategoriSama) {
                continue;
            }

            $unitSama = $lain->unit->whereIn('id', $unit)->pluck('kode')->implode(', ');
            $jenisSama = $lain->jenis->value === $nilai['jenis'];
            // Jendela [buka, tutup) beririsan bila buka A < tutup B dan buka B < tutup A.
            $jamBeririsan = $nilai['jam_mulai'] < $lain->jam_selesai && $lain->jam_mulai < $nilai['jam_selesai'];

            if ($jenisSama) {
                throw ValidationException::withMessages([
                    'hari' => "Sudah ada jam {$lain->jenis->label()} \"{$lain->nama}\" untuk {$unitSama} pada ".Hari::label($hariSama).'. '
                        .'Satu pegawai hanya punya satu sesi datang dan satu sesi pulang per hari: ubah harinya, unit/kategorinya, atau masa berlakunya.',
                ]);
            }
            if ($jamBeririsan) {
                throw ValidationException::withMessages([
                    'jam_mulai' => "Jam beririsan dengan \"{$lain->nama}\" ({$lain->labelJam()}, {$unitSama}, ".Hari::label($hariSama).'). Geser jamnya.',
                ]);
            }
        }
    }
}
