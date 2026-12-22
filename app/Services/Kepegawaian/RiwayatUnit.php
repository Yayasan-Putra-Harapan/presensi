<?php

namespace App\Services\Kepegawaian;

use App\Enums\KategoriPegawai;
use App\Enums\SumberRiwayatUnit;
use App\Exceptions\AksiDitolak;
use App\Models\RiwayatUnitPegawai;
use App\Models\User;
use App\Support\Hasil;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Riwayat unit & kategori pegawai per tanggal (PLAN 4.2, 5.2, M3). Master Data hanya menyimpan unit
 * sekarang tanpa tanggal mutasi/keluar, jadi riwayat dibuka & ditutup saat sinkronisasi/login:
 *
 *   baru                     -> buka mulai max(tanggal_masuk, PRESENSI_MULAI), bila keduanya kosong hari ini
 *   unit/kategori berubah    -> tutup lama (selesai = kemarin), buka baru (mulai = hari ini)
 *   nonaktif / dihapus       -> tutup (selesai = kemarin)
 *   aktif lagi               -> buka baru (mulai = hari ini)
 *
 * Tanggal sebenarnya bisa dibetulkan admin (ubahTanggal).
 */
final class RiwayatUnit
{
    /**
     * Sesuaikan riwayat dengan keadaan pegawai sekarang.
     *
     * @return 'dibuka'|'dipindah'|'ditutup'|null kejadian yang terjadi
     */
    public function sesuaikan(User $user, ?int $unitId, ?KategoriPegawai $kategori, bool $aktif, SumberRiwayatUnit $sumber, ?CarbonInterface $hariIni = null): ?string
    {
        $hariIni = CarbonImmutable::instance($hariIni ?? now())->startOfDay();
        $terbuka = RiwayatUnitPegawai::query()->where('user_id', $user->id)->whereNull('selesai')->orderByDesc('mulai')->first();

        if (! $aktif || $unitId === null || $kategori === null) {
            if ($terbuka === null) {
                return null;
            }
            $this->tutup($terbuka, $hariIni);

            return 'ditutup';
        }

        if ($terbuka !== null) {
            if ($terbuka->unit_id === $unitId && $terbuka->kategori === $kategori) {
                return null;
            }

            // Riwayat yang baru dibuka hari ini (atau dijadwalkan mulai nanti) cukup diganti isinya.
            if ($terbuka->mulai->greaterThanOrEqualTo($hariIni)) {
                $terbuka->update(['unit_id' => $unitId, 'kategori' => $kategori, 'sumber' => $sumber]);

                return 'dipindah';
            }

            $this->tutup($terbuka, $hariIni);
            $this->buka($user, $unitId, $kategori, $hariIni, $sumber);

            return 'dipindah';
        }

        $terakhir = RiwayatUnitPegawai::query()->where('user_id', $user->id)->orderByDesc('selesai')->first();
        $mulai = $terakhir === null ? $this->mulaiPertama($user, $hariIni) : $hariIni;
        if ($terakhir?->selesai !== null && $terakhir->selesai->greaterThanOrEqualTo($mulai)) {
            $mulai = $terakhir->selesai->addDay();
        }

        $this->buka($user, $unitId, $kategori, $mulai, $sumber);

        return 'dibuka';
    }

    /** Riwayat yang berlaku untuk pegawai itu pada tanggal itu. */
    public function pada(User $user, CarbonInterface $tanggal): ?RiwayatUnitPegawai
    {
        $hari = $tanggal->format('Y-m-d');

        return RiwayatUnitPegawai::query()
            ->with('unit')
            ->where('user_id', $user->id)
            ->whereDate('mulai', '<=', $hari)
            ->where(fn ($q) => $q->whereNull('selesai')->orWhereDate('selesai', '>=', $hari))
            ->orderByDesc('mulai')
            ->first();
    }

    /**
     * Riwayat banyak pegawai yang beririsan dengan rentang, dikelompokkan per user_id.
     *
     * @param  list<int>  $idPengguna
     * @return array<int, list<RiwayatUnitPegawai>>
     */
    public function dalamRentang(array $idPengguna, CarbonInterface $dari, CarbonInterface $sampai): array
    {
        if ($idPengguna === []) {
            return [];
        }

        $hasil = [];
        RiwayatUnitPegawai::query()
            ->whereIn('user_id', $idPengguna)
            ->whereDate('mulai', '<=', $sampai->format('Y-m-d'))
            ->where(fn ($q) => $q->whereNull('selesai')->orWhereDate('selesai', '>=', $dari->format('Y-m-d')))
            ->orderBy('mulai')
            ->get()
            ->each(function (RiwayatUnitPegawai $r) use (&$hasil) {
                $hasil[$r->user_id][] = $r;
            });

        return $hasil;
    }

    /**
     * Pegawai yang pernah berada di salah satu unit itu dalam rentang (untuk cakupan rekap kepala unit).
     *
     * @param  list<int>  $unitId
     * @return list<int> user_id
     */
    public function penggunaDiUnit(array $unitId, CarbonInterface $dari, CarbonInterface $sampai): array
    {
        if ($unitId === []) {
            return [];
        }

        /** @var list<int> $id */
        $id = RiwayatUnitPegawai::query()
            ->whereIn('unit_id', $unitId)
            ->whereDate('mulai', '<=', $sampai->format('Y-m-d'))
            ->where(fn ($q) => $q->whereNull('selesai')->orWhereDate('selesai', '>=', $dari->format('Y-m-d')))
            ->distinct()
            ->pluck('user_id')
            ->map(fn ($v) => (int) $v)
            ->all();

        return $id;
    }

    /** @return Collection<int, RiwayatUnitPegawai> */
    public function daftar(User $user): Collection
    {
        return RiwayatUnitPegawai::query()->with('unit')->where('user_id', $user->id)->orderByDesc('mulai')->get();
    }

    /**
     * Admin membetulkan tanggal mutasi/keluar yang sebenarnya (PLAN 4.2, M3).
     *
     * @return Hasil<RiwayatUnitPegawai>
     */
    public function ubahTanggal(RiwayatUnitPegawai $riwayat, string $mulai, ?string $selesai, ?string $keterangan): Hasil
    {
        if ($selesai !== null && $selesai < $mulai) {
            throw new AksiDitolak('Tanggal selesai tidak boleh sebelum tanggal mulai.', 422);
        }

        if ($selesai === null) {
            $lainTerbuka = RiwayatUnitPegawai::query()->where('user_id', $riwayat->user_id)->whereKeyNot($riwayat->id)->whereNull('selesai')->exists();
            if ($lainTerbuka) {
                throw new AksiDitolak('Pegawai ini sudah punya riwayat yang masih berlaku. Hanya satu riwayat yang boleh tanpa tanggal selesai.', 422);
            }
        }

        $bentrok = RiwayatUnitPegawai::query()
            ->with('unit')
            ->where('user_id', $riwayat->user_id)
            ->whereKeyNot($riwayat->id)
            ->where(fn ($q) => $q->whereNull('selesai')->orWhereDate('selesai', '>=', $mulai))
            ->when($selesai !== null, fn ($q) => $q->whereDate('mulai', '<=', $selesai))
            ->first();

        if ($bentrok !== null) {
            $sampai = $bentrok->selesai?->translatedFormat('j M Y') ?? 'sekarang';

            throw new AksiDitolak("Rentang ini beririsan dengan riwayat {$bentrok->unit->kode} ({$bentrok->mulai->translatedFormat('j M Y')} – {$sampai}). Ubah riwayat itu dulu.", 422);
        }

        $riwayat->update([
            'mulai' => $mulai,
            'selesai' => $selesai,
            'sumber' => SumberRiwayatUnit::Admin,
            'keterangan' => $keterangan !== null && trim($keterangan) !== '' ? trim($keterangan) : $riwayat->keterangan,
        ]);

        return new Hasil('Tanggal riwayat unit diperbarui. Rekap ikut dihitung ulang.', $riwayat->load('unit'));
    }

    private function buka(User $user, int $unitId, KategoriPegawai $kategori, CarbonImmutable $mulai, SumberRiwayatUnit $sumber): void
    {
        RiwayatUnitPegawai::query()->create([
            'user_id' => $user->id,
            'unit_id' => $unitId,
            'kategori' => $kategori,
            'mulai' => $mulai->format('Y-m-d'),
            'selesai' => null,
            'sumber' => $sumber,
        ]);
    }

    /** Tutup per kemarin. Riwayat yang belum sempat berlaku (mulai hari ini atau nanti) dihapus saja. */
    private function tutup(RiwayatUnitPegawai $riwayat, CarbonImmutable $hariIni): void
    {
        if ($riwayat->mulai->greaterThanOrEqualTo($hariIni)) {
            $riwayat->delete();

            return;
        }

        $riwayat->update(['selesai' => $hariIni->subDay()->format('Y-m-d')]);
    }

    private function mulaiPertama(User $user, CarbonImmutable $hariIni): CarbonImmutable
    {
        $masuk = $user->tanggal_masuk?->startOfDay();
        $mulaiAplikasi = config('presensi.mulai');
        $aplikasi = is_string($mulaiAplikasi) ? CarbonImmutable::parse($mulaiAplikasi, $hariIni->getTimezone())->startOfDay() : null;

        return match (true) {
            $masuk === null && $aplikasi === null => $hariIni,
            $masuk === null => $aplikasi,
            $aplikasi === null => $masuk,
            default => $masuk->greaterThan($aplikasi) ? $masuk : $aplikasi,
        };
    }
}
