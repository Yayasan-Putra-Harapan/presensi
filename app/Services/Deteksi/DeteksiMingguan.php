<?php

namespace App\Services\Deteksi;

use App\Enums\JenisDeteksi;
use App\Enums\StatusSinkronisasi;
use App\Models\RiwayatDeteksi;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Throwable;

/**
 * Batch deteksi mingguan (PLAN SiBoard 4.6), Senin 00.01 untuk minggu lalu:
 *   1. fake GPS lewat ml-service (isolation forest)
 *   2. titip absen (aturan, di Laravel)
 * Masing-masing dicatat di riwayat_deteksi. Bila ml-service mati, bagian fake GPS `gagal` tetapi titip
 * absen tetap jalan; presensi pegawai tidak terpengaruh sama sekali dan batch bisa diulang.
 */
final class DeteksiMingguan
{
    public function __construct(
        private readonly DeteksiFakeGps $fakeGps,
        private readonly DeteksiTitipAbsen $titipAbsen,
    ) {}

    /** Senin dari minggu yang memuat tanggal itu (waktu lokal). */
    public static function senin(CarbonInterface|string|null $tanggal = null): CarbonImmutable
    {
        $t = $tanggal === null ? CarbonImmutable::now() : CarbonImmutable::parse($tanggal);

        return $t->startOfWeek(CarbonInterface::MONDAY)->startOfDay();
    }

    public static function mingguLalu(): CarbonImmutable
    {
        return self::senin()->subWeek();
    }

    /**
     * @return array{fake_gps: RiwayatDeteksi, titip_absen: RiwayatDeteksi}
     */
    public function jalankan(CarbonImmutable $minggu, string $pemicu, ?User $oleh = null): array
    {
        $senin = self::senin($minggu);
        if ($senin->greaterThan(self::senin())) {
            throw new InvalidArgumentException('Minggu yang belum berjalan tidak bisa dideteksi.');
        }

        $kunci = Cache::lock('deteksi-mingguan', 600);
        if (! $kunci->get()) {
            throw new DeteksiSedangBerjalan('Deteksi lain sedang berjalan. Coba lagi beberapa saat lagi.');
        }

        try {
            return [
                'fake_gps' => $this->bagian(JenisDeteksi::FakeGps, $senin, $pemicu, $oleh, fn (RiwayatDeteksi $r) => $this->fakeGps->jalankan($senin, $r)),
                'titip_absen' => $this->bagian(JenisDeteksi::TitipAbsen, $senin, $pemicu, $oleh, fn (RiwayatDeteksi $r) => $this->titipAbsen->jalankan($senin, $r)),
            ];
        } finally {
            $kunci->release();
        }
    }

    /** @param  callable(RiwayatDeteksi): void  $kerja */
    private function bagian(JenisDeteksi $jenis, CarbonImmutable $senin, string $pemicu, ?User $oleh, callable $kerja): RiwayatDeteksi
    {
        $riwayat = RiwayatDeteksi::query()->create([
            'jenis' => $jenis,
            'minggu_mulai' => $senin->format('Y-m-d'),
            'status' => StatusSinkronisasi::Berjalan,
            'pemicu' => $pemicu,
            'dipicu_oleh' => $oleh?->id,
            'mulai_at' => CarbonImmutable::now(),
        ]);

        try {
            $kerja($riwayat);
            $riwayat->status = StatusSinkronisasi::Sukses;
        } catch (Throwable $e) {
            report($e);
            $riwayat->status = StatusSinkronisasi::Gagal;
            $riwayat->pesan = $e instanceof LayananMlTidakTersedia ? $e->getMessage() : 'Galat: '.$e->getMessage();
        }

        $riwayat->selesai_at = CarbonImmutable::now();
        $riwayat->save();

        return $riwayat;
    }
}
