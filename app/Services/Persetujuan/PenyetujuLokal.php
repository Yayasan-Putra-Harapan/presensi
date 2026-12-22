<?php

namespace App\Services\Persetujuan;

use App\Enums\Role;
use App\Models\PenyetujuUnit;
use App\Models\User;
use App\Services\Kepegawaian\RiwayatUnit;
use App\Services\MasterData\PemetaanPegawai;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * MODUL SEMENTARA, lihat PLAN 5.5 & 7.5. Implementasi PenentuPenyetuju dari tabel `penyetuju_unit`
 * (ditunjuk admin/sdm lewat Pengaturan → Penyetuju) dan peran Master Data.
 *
 * Tiap instance menyimpan hasil baca per unit selama satu permintaan (didaftarkan tidak sebagai
 * singleton), jadi kotak Persetujuan dengan banyak pengajuan tidak membaca tabel berulang-ulang.
 */
final class PenyetujuLokal implements PenentuPenyetuju
{
    /** @var array<int, Collection<int, User>> */
    private array $ditunjukPerUnit = [];

    /** @var array<int, Collection<int, User>> */
    private array $kepalaPerUnit = [];

    /** @var Collection<int, User>|null */
    private ?Collection $cadangan = null;

    /** @var array<int, list<int>> */
    private array $unitPetugas = [];

    public function __construct(private readonly RiwayatUnit $riwayat) {}

    public function penyetujuUntuk(User $pemohon, CarbonInterface $tanggal): array
    {
        $unitId = $this->riwayat->pada($pemohon, $tanggal)->unit_id ?? $pemohon->unit_id;
        $bukanPemohon = fn (User $u) => $u->id !== $pemohon->id;

        if ($unitId !== null) {
            $ditunjuk = $this->ditunjukDi($unitId)->filter($bukanPemohon)->values();
            if ($ditunjuk->isNotEmpty()) {
                return ['tingkat' => self::TINGKAT_DITUNJUK, 'unit_id' => $unitId, 'penyetuju' => $ditunjuk];
            }

            $kepala = $this->kepalaDi($unitId)->filter($bukanPemohon)->values();
            if ($kepala->isNotEmpty()) {
                return ['tingkat' => self::TINGKAT_KEPALA_SEKOLAH, 'unit_id' => $unitId, 'penyetuju' => $kepala];
            }
        }

        return ['tingkat' => self::TINGKAT_CADANGAN, 'unit_id' => $unitId, 'penyetuju' => $this->cadangan()->filter($bukanPemohon)->values()];
    }

    public function bolehMenyetujui(User $petugas, User $pemohon, CarbonInterface $tanggal): bool
    {
        if ($petugas->id === $pemohon->id || ! $petugas->is_active) {
            return false;
        }

        if ($petugas->punyaRole(Role::Admin, Role::Sdm)) {
            return true;
        }

        return $this->penyetujuUntuk($pemohon, $tanggal)['penyetuju']->contains('id', $petugas->id);
    }

    public function unitYangDisetujui(User $petugas): array
    {
        if (! $petugas->is_active) {
            return [];
        }

        return $this->unitPetugas[$petugas->id] ??= $this->hitungUnitYangDisetujui($petugas);
    }

    /** @return list<int> */
    private function hitungUnitYangDisetujui(User $petugas): array
    {
        /** @var list<int> $unit */
        $unit = PenyetujuUnit::query()->where('user_id', $petugas->id)->pluck('unit_id')->map(fn ($v) => (int) $v)->all();

        // Kepala sekolah menjadi penyetuju unitnya selama unit itu belum punya penyetuju yang ditunjuk.
        if ($petugas->kepalaUnit() && $petugas->unit_id !== null && ! in_array($petugas->unit_id, $unit, true)
            && $this->ditunjukDi($petugas->unit_id)->isEmpty()) {
            $unit[] = $petugas->unit_id;
        }

        return array_values(array_unique($unit));
    }

    public function ditunjuk(User $petugas): bool
    {
        return PenyetujuUnit::query()->where('user_id', $petugas->id)->exists();
    }

    /** @return Collection<int, User> */
    private function ditunjukDi(int $unitId): Collection
    {
        return $this->ditunjukPerUnit[$unitId] ??= User::query()
            ->aktif()
            ->whereIn('id', PenyetujuUnit::query()->where('unit_id', $unitId)->select('user_id'))
            ->orderBy('name')
            ->get()
            ->toBase();
    }

    /** @return Collection<int, User> */
    private function kepalaDi(int $unitId): Collection
    {
        return $this->kepalaPerUnit[$unitId] ??= User::query()
            ->aktif()
            ->pegawai()
            ->where('unit_id', $unitId)
            ->whereJsonContains('peran_master', PemetaanPegawai::PERAN_KEPALA_SEKOLAH)
            ->orderBy('name')
            ->get()
            ->toBase();
    }

    /**
     * sdm dan pimpinan (ketua_yayasan).
     *
     * @return Collection<int, User>
     */
    private function cadangan(): Collection
    {
        return $this->cadangan ??= User::query()
            ->aktif()
            ->where(fn ($q) => $q
                ->where('role', Role::Sdm->value)
                ->orWhere(fn ($p) => $p->whereNotNull('master_karyawan_id')->whereJsonContains('peran_master', PemetaanPegawai::PERAN_KETUA_YAYASAN)))
            ->orderBy('name')
            ->get()
            ->toBase();
    }
}
