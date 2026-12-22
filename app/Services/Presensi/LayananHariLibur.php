<?php

namespace App\Services\Presensi;

use App\Models\HariLibur;
use App\Support\Hasil;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Hari libur presensi (Pengaturan → Hari Libur), admin & sdm. Tanpa unit = libur semua unit; dengan
 * unit = libur unit itu saja (mis. ujian SD, SMP tetap masuk). Status dihitung, jadi menambah libur
 * di tanggal lampau langsung menghapus "alpa" pada tanggal itu.
 */
final class LayananHariLibur
{
    /**
     * Libur yang belum lewat dulu (terdekat di atas), lalu yang sudah lewat (terbaru dulu).
     *
     * @return Collection<int, HariLibur>
     */
    public function daftar(): Collection
    {
        $hariIni = now()->format('Y-m-d');

        return HariLibur::query()
            ->with('unit:id,kode,nama')
            ->orderByRaw('selesai < ? ASC', [$hariIni])
            ->orderByRaw('CASE WHEN selesai >= ? THEN mulai END ASC', [$hariIni])
            ->orderByDesc('mulai')
            ->limit(200)
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Hasil<HariLibur>
     */
    public function simpan(array $data): Hasil
    {
        $libur = DB::transaction(function () use ($data) {
            $libur = HariLibur::query()->create($this->normalisasi($data));
            $libur->unit()->sync($this->idUnit($data));

            return $libur;
        });

        return new Hasil("Hari libur \"{$libur->keterangan}\" disimpan.", $libur->load('unit'));
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Hasil<HariLibur>
     */
    public function perbarui(HariLibur $libur, array $data): Hasil
    {
        DB::transaction(function () use ($libur, $data) {
            $libur->update($this->normalisasi($data));
            $libur->unit()->sync($this->idUnit($data));
        });

        return new Hasil("Hari libur \"{$libur->keterangan}\" diperbarui.", $libur->load('unit'));
    }

    /** @return Hasil<null> */
    public function hapus(HariLibur $libur): Hasil
    {
        $libur->delete();

        return new Hasil("Hari libur \"{$libur->keterangan}\" dihapus. Jam kerja pada tanggal itu kembali wajib.");
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{mulai: string, selesai: string, keterangan: string}
     */
    private function normalisasi(array $data): array
    {
        return [
            'mulai' => (string) $data['mulai'],
            'selesai' => (string) ($data['selesai'] ?? $data['mulai']),
            'keterangan' => trim((string) $data['keterangan']),
        ];
    }

    /**
     * Kosong = semua unit.
     *
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    private function idUnit(array $data): array
    {
        /** @var array<mixed> $id */
        $id = $data['unit_ids'] ?? [];

        return array_values(array_unique(array_map('intval', $id)));
    }
}
