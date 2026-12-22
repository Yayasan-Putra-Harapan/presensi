<?php

namespace App\Services\MasterData;

use App\Models\Unit;
use App\Services\MasterData\Data\UnitMaster;

/**
 * Menulis unit Master Data ke tabel cermin `unit`. Juga dipakai cermin gedung & pegawai bila unit yang
 * dirujuk belum ada (sinkronisasi sebagian, atau login sebelum sinkronisasi pertama).
 */
final class CerminUnit
{
    /** @var array<int, int> master_unit_id => unit.id (cache satu proses) */
    private array $peta = [];

    public function simpan(UnitMaster $u, RingkasanSinkron $catat): Unit
    {
        $unit = Unit::query()->where('master_unit_id', $u->id)->first() ?? (new Unit)->forceFill(['master_unit_id' => $u->id]);
        $baru = ! $unit->exists;
        $aktifSebelumnya = $baru || $unit->is_active;

        $unit->forceFill([
            'kode' => $u->kode,
            'nama' => $u->nama,
            'jenjang' => $u->jenjang,
            'is_active' => $u->aktif,
        ]);
        $berubah = $unit->isDirty();
        $unit->synced_at = now();
        $unit->save();

        $this->peta[$u->id] = $unit->id;

        if ($aktifSebelumnya && ! $unit->is_active) {
            $catat->tambah('dinonaktifkan');
        }

        $catat->tambah(match (true) {
            $baru => 'dibuat',
            $berubah => 'diperbarui',
            default => 'tetap',
        });

        return $unit;
    }

    /**
     * id unit lokal untuk unit Master Data itu. Unit yang belum dicerminkan dibuat dari objek `unit`
     * bersarang; tanpa objek itu hasilnya null.
     */
    public function idLokal(?int $masterUnitId, ?UnitMaster $bersarang = null): ?int
    {
        if ($masterUnitId === null) {
            return null;
        }

        if (isset($this->peta[$masterUnitId])) {
            return $this->peta[$masterUnitId];
        }

        $id = Unit::query()->where('master_unit_id', $masterUnitId)->value('id');

        if ($id === null && $bersarang !== null && $bersarang->id === $masterUnitId) {
            $id = $this->simpan($bersarang, new RingkasanSinkron)->id;
        }

        if (is_int($id)) {
            $this->peta[$masterUnitId] = $id;
        }

        return is_int($id) ? $id : null;
    }

    /**
     * Unit yang tidak lagi dikirim Master Data (dihapus) dinonaktifkan; riwayat & jam kerja tetap ada.
     *
     * @param  list<int>  $idTerlihat
     */
    public function tandaiYangHilang(array $idTerlihat, RingkasanSinkron $catat): void
    {
        $hilang = Unit::query()->whereNotIn('master_unit_id', $idTerlihat)->where('is_active', true)->get();

        foreach ($hilang as $unit) {
            $unit->forceFill(['is_active' => false, 'synced_at' => now()])->save();
            $catat->tambah('hilang');
            $catat->tambah('dinonaktifkan');
        }
    }

    public function lupakan(): void
    {
        $this->peta = [];
    }
}
