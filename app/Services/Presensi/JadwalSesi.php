<?php

namespace App\Services\Presensi;

use App\Enums\KeadaanSesi;
use App\Models\HariLibur;
use App\Models\RiwayatUnitPegawai;
use App\Models\SesiPresensi;
use App\Models\User;
use App\Services\Kepegawaian\RiwayatUnit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Sesi mana yang wajib diikuti siapa pada tanggal tertentu (PLAN 5.2):
 *
 *   wajib(u, s, d) = u.wajib_presensi
 *                  ∧ ada riwayat unit u yang mencakup d (dibuka sejak tanggal_masuk, ditutup saat nonaktif/mutasi)
 *                  ∧ d ≥ tanggal_masuk u ∧ d ≥ PRESENSI_MULAI
 *                  ∧ unit u pada d ∈ unit s ∧ kategori u pada d ∈ kategori s
 *                  ∧ s berlaku pada d (aktif, hari, masa berlaku)
 *                  ∧ tidak ada hari libur pada d untuk unit u atau untuk semua unit
 *
 * Unit & kategori dibaca per tanggal dari riwayat, sehingga rekap bulan lalu pegawai yang pindah unit
 * atau sudah keluar tetap benar. Sesi nonaktif dianggap tidak ada (juga untuk tanggal lampau); untuk
 * mengakhiri jam kerja tanpa mengubah rekap lama, isi `berlaku_sampai`.
 */
final class JadwalSesi
{
    public function __construct(private readonly RiwayatUnit $riwayat) {}

    /**
     * Sesi wajib banyak pegawai sekaligus untuk setiap tanggal dalam rentang (termasuk ujungnya). Sesi,
     * hari libur, dan riwayat unit dimuat sekali, jadi aman untuk rekap sebulan satu yayasan.
     * Tanggal tanpa sesi wajib tidak dicantumkan.
     *
     * @param  iterable<User>  $pengguna
     * @return array<int, array<string, JadwalHari>> [user_id => [tanggal => jadwal]], urut tanggal
     */
    public function untukBanyak(iterable $pengguna, CarbonInterface $dari, CarbonInterface $sampai): array
    {
        $tanggal = [];
        $akhir = $sampai->format('Y-m-d');
        for ($d = CarbonImmutable::instance($dari)->startOfDay(); $d->format('Y-m-d') <= $akhir; $d = $d->addDay()) {
            $tanggal[] = $d;
        }

        $id = [];
        $hasil = [];
        foreach ($pengguna as $u) {
            $hasil[$u->id] = [];
            if ($u->dariMaster() && $u->wajib_presensi) {
                $id[] = $u->id;
            }
        }
        if ($id === [] || $tanggal === []) {
            return $hasil;
        }

        $sesiAktif = $this->sesiAktif();
        $libur = $this->liburDalam($dari, $sampai);
        $riwayat = $this->riwayat->dalamRentang($id, $dari, $sampai);
        $mulaiAplikasi = config('presensi.mulai');

        foreach ($pengguna as $u) {
            if (! in_array($u->id, $id, true)) {
                continue;
            }
            $riwayatPengguna = $riwayat[$u->id] ?? [];
            $masuk = $u->tanggal_masuk?->format('Y-m-d');

            foreach ($tanggal as $d) {
                $hari = $d->format('Y-m-d');
                if (($masuk !== null && $hari < $masuk) || (is_string($mulaiAplikasi) && $hari < $mulaiAplikasi)) {
                    continue;
                }

                $r = $this->riwayatPada($riwayatPengguna, $hari);
                if ($r === null || $libur->contains(fn (HariLibur $l) => $l->berlaku($hari, $r->unit_id))) {
                    continue;
                }

                $sesi = $sesiAktif
                    ->filter(fn (SesiPresensi $s) => $s->berlakuPada($d) && $s->untukKategori($r->kategori) && $s->untukUnit($r->unit_id))
                    ->values();

                if ($sesi->isNotEmpty()) {
                    $hasil[$u->id][$hari] = new JadwalHari($hari, $r->unit_id, $r->kategori, $sesi);
                }
            }
        }

        return $hasil;
    }

    /**
     * @return array<string, JadwalHari>
     */
    public function untukRentang(User $pengguna, CarbonInterface $dari, CarbonInterface $sampai): array
    {
        return $this->untukBanyak([$pengguna], $dari, $sampai)[$pengguna->id];
    }

    public function hariUntuk(User $pengguna, ?CarbonInterface $tanggal = null): ?JadwalHari
    {
        $tanggal ??= now();

        return $this->untukRentang($pengguna, $tanggal, $tanggal)[$tanggal->format('Y-m-d')] ?? null;
    }

    /**
     * Sesi yang wajib diikuti pegawai pada tanggal itu.
     *
     * @return Collection<int, SesiPresensi>
     */
    public function untuk(User $pengguna, ?CarbonInterface $tanggal = null): Collection
    {
        return $this->hariUntuk($pengguna, $tanggal)->sesi ?? new Collection;
    }

    /**
     * Sesi pegawai yang sedang dibuka saat itu.
     *
     * @return Collection<int, SesiPresensi>
     */
    public function dibukaUntuk(User $pengguna, ?CarbonInterface $waktu = null): Collection
    {
        $waktu ??= now();

        return $this->untuk($pengguna, $waktu)
            ->filter(fn (SesiPresensi $s) => $s->keadaan($waktu) === KeadaanSesi::Dibuka)
            ->values();
    }

    /**
     * Semua sesi aktif yang berlaku pada tanggal itu (opsional: hanya untuk unit tertentu).
     *
     * @param  list<int>|null  $unitId  null = semua unit
     * @return Collection<int, SesiPresensi>
     */
    public function berlaku(?CarbonInterface $tanggal = null, ?array $unitId = null): Collection
    {
        $tanggal ??= now();

        return $this->sesiAktif()
            ->filter(fn (SesiPresensi $s) => $s->berlakuPada($tanggal)
                && ($unitId === null || $s->unit->pluck('id')->intersect($unitId)->isNotEmpty()))
            ->values();
    }

    /**
     * Hari libur yang mencakup tanggal itu.
     *
     * @return Collection<int, HariLibur>
     */
    public function libur(CarbonInterface $tanggal): Collection
    {
        return $this->liburDalam($tanggal, $tanggal);
    }

    /** Keterangan libur unit pegawai pada tanggal itu; null = bukan hari libur. */
    public function liburPengguna(User $pengguna, ?CarbonInterface $tanggal = null): ?string
    {
        $tanggal ??= now();
        $unit = $this->riwayat->pada($pengguna, $tanggal)->unit_id ?? $pengguna->unit_id;

        return $this->libur($tanggal)->first(fn (HariLibur $l) => $l->berlaku($tanggal, $unit))?->keterangan;
    }

    /** @return Collection<int, SesiPresensi> */
    private function sesiAktif(): Collection
    {
        return SesiPresensi::query()
            ->aktif()
            ->with(['unit:id,kode,nama', 'gedung:id,kode,nama,unit_id,poligon,is_active'])
            ->urutJam()
            ->get();
    }

    /** @return Collection<int, HariLibur> */
    private function liburDalam(CarbonInterface $dari, CarbonInterface $sampai): Collection
    {
        return HariLibur::query()
            ->with('unit:id')
            ->whereDate('mulai', '<=', $sampai->format('Y-m-d'))
            ->whereDate('selesai', '>=', $dari->format('Y-m-d'))
            ->get();
    }

    /** @param  list<RiwayatUnitPegawai>  $riwayat */
    private function riwayatPada(array $riwayat, string $hari): ?RiwayatUnitPegawai
    {
        $hasil = null;
        foreach ($riwayat as $r) {
            if ($r->mencakup($hari)) {
                $hasil = $r; // riwayat terurut mulai: yang terakhir mulai menang bila (keliru) tumpang tindih
            }
        }

        return $hasil;
    }
}
