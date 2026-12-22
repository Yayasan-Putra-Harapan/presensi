<?php

namespace App\Services\Cuti;

use App\Exceptions\AksiDitolak;
use App\Models\IzinPegawai;
use App\Models\JenisCuti;
use App\Models\PenyesuaianKuotaCuti;
use App\Support\Hasil;
use Illuminate\Database\Eloquent\Collection;

/**
 * MODUL SEMENTARA, lihat PLAN 5.6 & 7.5. Jenis cuti (Pengaturan → Jenis Cuti), oleh admin & sdm.
 * Angka awal hanya contoh; angka final mengikuti peraturan yayasan (R14).
 */
final class LayananJenisCuti
{
    /** @return Collection<int, JenisCuti> */
    public function daftar(): Collection
    {
        return JenisCuti::query()->orderByDesc('is_active')->urut()->get();
    }

    /**
     * @param  array<string, mixed>  $data  hasil JenisCutiRequest
     * @return Hasil<JenisCuti>
     */
    public function simpan(array $data): Hasil
    {
        $jenis = JenisCuti::query()->create($this->normalisasi($data));

        return new Hasil("Jenis cuti {$jenis->nama} ditambahkan.", $jenis);
    }

    /**
     * Kode tidak bisa diubah setelah dipakai (kunci ekspor lintas aplikasi).
     *
     * @param  array<string, mixed>  $data
     * @return Hasil<JenisCuti>
     */
    public function perbarui(JenisCuti $jenis, array $data): Hasil
    {
        $nilai = $this->normalisasi($data);
        if ($nilai['kode'] !== $jenis->kode && $this->dipakai($jenis)) {
            throw new AksiDitolak("Kode {$jenis->kode} sudah dipakai pengajuan cuti, jadi tidak bisa diganti.", 422);
        }

        $jenis->update($nilai);

        return new Hasil("Jenis cuti {$jenis->nama} diperbarui. Sisa kuota langsung dihitung dengan aturan baru.", $jenis);
    }

    /** @return Hasil<null> */
    public function hapus(JenisCuti $jenis): Hasil
    {
        if ($this->dipakai($jenis)) {
            throw new AksiDitolak("{$jenis->nama} sudah dipakai pengajuan atau penyesuaian kuota. Nonaktifkan saja.");
        }

        $jenis->delete();

        return new Hasil("Jenis cuti {$jenis->nama} dihapus.");
    }

    private function dipakai(JenisCuti $jenis): bool
    {
        return IzinPegawai::query()->where('jenis_cuti_id', $jenis->id)->exists()
            || PenyesuaianKuotaCuti::query()->where('jenis_cuti_id', $jenis->id)->exists();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalisasi(array $data): array
    {
        /** @var array<mixed> $status */
        $status = $data['status_kepegawaian'] ?? [];
        $status = array_values(array_unique(array_filter(array_map(fn ($s) => mb_strtolower(trim((string) $s)), $status))));
        $jatah = $data['jatah'] ?? null;
        $keterangan = $data['keterangan'] ?? null;

        return [
            'kode' => mb_strtolower(trim((string) $data['kode'])),
            'nama' => trim((string) $data['nama']),
            'jatah' => $jatah === null || $jatah === '' ? null : (int) $jatah,
            'jatah_per' => (string) $data['jatah_per'],
            'satuan' => (string) $data['satuan'],
            'masa_kerja_min_bulan' => (int) ($data['masa_kerja_min_bulan'] ?? 0),
            'status_kepegawaian' => $status === [] ? null : $status,
            'wajib_bukti' => (bool) ($data['wajib_bukti'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
            'urutan' => (int) ($data['urutan'] ?? 0),
            'keterangan' => is_string($keterangan) && trim($keterangan) !== '' ? trim($keterangan) : null,
        ];
    }
}
