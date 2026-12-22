<?php

namespace App\Services\MasterData;

use App\Enums\StatusMaster;
use App\Enums\StatusSinkronisasi;
use App\Models\RiwayatSinkronisasi;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Menarik unit, bangunan, dan pegawai dari Master Data ke tabel cermin (PLAN 4.2), lalu mencatat
 * hasilnya di `sinkronisasi_master`. Urutannya selalu unit → gedung → pegawai, karena gedung & pegawai
 * merujuk unit.
 *
 * Setiap bagian ditarik lengkap dulu sebelum ada yang ditulis, jadi bila Master Data gagal di tengah
 * jalan tidak ada perubahan setengah jadi pada bagian tersebut. Hanya satu sinkronisasi berjalan dalam
 * satu waktu (cache lock). Database yang isinya dari sumber lain (fixture vs server sungguhan) ditolak, lihat
 * PenjagaSumber.
 *
 * Pegawai yang tidak muncul di GET /karyawan dicek satu per satu dengan GET /karyawan/{id}: 404 berarti
 * dihapus; 200 berarti hanya terlewat (daftar bergeser saat ditarik) dan diperbarui dari detailnya.
 */
final class Sinkronisasi
{
    public const BAGIAN = ['unit', 'gedung', 'pegawai'];

    private const KUNCI = 'sinkronisasi-master-data';

    public function __construct(
        private readonly MasterDataClient $client,
        private readonly CerminUnit $cerminUnit,
        private readonly CerminGedung $cerminGedung,
        private readonly CerminPegawai $cerminPegawai,
        private readonly PenjagaSumber $penjaga,
    ) {}

    /**
     * @param  list<string>  $bagian
     *
     * @throws SinkronisasiSedangBerjalan
     */
    public function jalankan(array $bagian = self::BAGIAN, string $pemicu = 'manual', ?User $oleh = null): RiwayatSinkronisasi
    {
        $bagian = array_values(array_intersect(self::BAGIAN, $bagian));
        $bagian = $bagian === [] ? self::BAGIAN : $bagian;

        $kunci = Cache::lock(self::KUNCI, 30 * 60);

        if (! $kunci->get()) {
            throw new SinkronisasiSedangBerjalan;
        }

        try {
            $this->tutupYangTerhenti();
            $this->cerminUnit->lupakan();

            $riwayat = RiwayatSinkronisasi::query()->create([
                'status' => StatusSinkronisasi::Berjalan,
                'sumber' => $this->client->sumber(),
                'pemicu' => $pemicu,
                'dipicu_oleh' => $oleh?->id,
                'bagian' => $bagian,
                'mulai_at' => now(),
            ]);

            $ringkasan = [];

            try {
                if (($bentrok = $this->penjaga->bentrok()) !== null) {
                    throw new MasterDataTidakTersedia($bentrok);
                }

                foreach ($bagian as $b) {
                    $hasil = match ($b) {
                        'unit' => $this->unit(),
                        'gedung' => $this->gedung(),
                        default => $this->pegawai(),
                    };
                    $ringkasan[$b] = $hasil->toArray();
                }

                $riwayat->update([
                    'status' => StatusSinkronisasi::Sukses,
                    'ringkasan' => $ringkasan,
                    'pesan' => self::pesanSukses($ringkasan),
                    'selesai_at' => now(),
                ]);
            } catch (MasterDataTidakTersedia $e) {
                $riwayat->update([
                    'status' => StatusSinkronisasi::Gagal,
                    'ringkasan' => $ringkasan === [] ? null : $ringkasan,
                    'pesan' => $e->getMessage(),
                    'selesai_at' => now(),
                ]);
            } catch (Throwable $e) {
                $riwayat->update([
                    'status' => StatusSinkronisasi::Gagal,
                    'ringkasan' => $ringkasan === [] ? null : $ringkasan,
                    'pesan' => 'Kesalahan tak terduga ('.class_basename($e).'). Detail ada di log aplikasi.',
                    'selesai_at' => now(),
                ]);

                throw $e;
            }

            return $riwayat;
        } finally {
            $kunci->release();
        }
    }

    public function sedangBerjalan(): bool
    {
        $kunci = Cache::lock(self::KUNCI, 1);

        if ($kunci->get()) {
            $kunci->release();

            return false;
        }

        return true;
    }

    private function unit(): RingkasanSinkron
    {
        $daftar = $this->client->unit();
        $catat = new RingkasanSinkron;
        $catat->tambah('diterima', count($daftar));

        $id = [];
        foreach ($daftar as $u) {
            $id[] = $u->id;
            $this->cerminUnit->simpan($u, $catat);
        }

        // Daftar kosong tidak dianggap "semua unit dihapus".
        if ($daftar !== []) {
            $this->cerminUnit->tandaiYangHilang($id, $catat);
        }

        return $catat;
    }

    private function gedung(): RingkasanSinkron
    {
        $daftar = $this->client->bangunan();
        $catat = new RingkasanSinkron;
        $catat->tambah('diterima', count($daftar));

        $id = [];
        foreach ($daftar as $b) {
            $id[] = $b->id;
            $this->cerminGedung->simpan($b, $catat);
        }

        if ($daftar !== []) {
            $this->cerminGedung->tandaiYangHilang($id, $catat);
        }

        return $catat;
    }

    private function pegawai(): RingkasanSinkron
    {
        $daftar = $this->client->karyawan();
        $catat = new RingkasanSinkron;
        $catat->tambah('diterima', count($daftar));

        // Respons kosong (token salah, database master kosong) tidak boleh menonaktifkan semua pegawai.
        if ($daftar === [] && User::query()->pegawai()->exists()) {
            throw new MasterDataTidakTersedia(
                'Master Data mengembalikan 0 pegawai. Sinkronisasi dibatalkan agar pegawai yang ada tidak ikut dinonaktifkan.',
            );
        }

        $id = [];
        foreach ($daftar as $k) {
            $id[] = $k->id;
            $this->cerminPegawai->simpan($k, $catat);
        }

        $hilang = User::query()
            ->pegawai()
            ->whereNotIn('master_karyawan_id', $id)
            ->where(fn ($q) => $q->whereNull('status_master')->orWhere('status_master', '!=', StatusMaster::Dihapus->value))
            ->get();

        foreach ($hilang as $user) {
            $detail = $this->client->karyawanSatu((int) $user->master_karyawan_id);

            if ($detail === null) {
                $this->cerminPegawai->tandaiDihapus($user, $catat);
            } else {
                $catat->tambah('terlewat_diperbarui');
                $this->cerminPegawai->simpan($detail, $catat);
            }
        }

        return $catat;
    }

    /** Proses yang mati di tengah jalan meninggalkan status "berjalan"; tandai gagal. */
    private function tutupYangTerhenti(): void
    {
        RiwayatSinkronisasi::query()
            ->where('status', StatusSinkronisasi::Berjalan)
            ->update([
                'status' => StatusSinkronisasi::Gagal,
                'pesan' => 'Terhenti sebelum selesai (proses dihentikan atau waktu habis).',
                'selesai_at' => now(),
            ]);
    }

    /**
     * Contoh: "Unit: tidak ada perubahan. Gedung: 1 area diperbarui. Pegawai: 3 dibuat, 1 mutasi unit."
     *
     * @param  array<string, array{jumlah: array<string, int>, konflik: list<string>}>  $ringkasan
     */
    public static function pesanSukses(array $ringkasan): string
    {
        $label = [
            'dibuat' => 'dibuat',
            'diperbarui' => 'diperbarui',
            'area_diperbarui' => 'area diperbarui dari Master Data',
            'riwayat_dipindah' => 'mutasi unit/kategori',
            'dinonaktifkan' => 'dinonaktifkan',
            'dihapus' => 'dihapus di Master Data',
            'diaktifkan_kembali' => 'diaktifkan kembali',
            'konflik' => 'konflik',
        ];

        $kalimat = [];
        foreach ($ringkasan as $bagian => $isi) {
            $rincian = [];
            foreach ($label as $kunci => $teks) {
                $n = $isi['jumlah'][$kunci] ?? 0;
                if ($n > 0) {
                    $rincian[] = "{$n} {$teks}";
                }
            }

            $kalimat[] = ucfirst($bagian).': '.($rincian === [] ? 'tidak ada perubahan' : implode(', ', $rincian));
        }

        return implode('. ', $kalimat).'.';
    }
}
