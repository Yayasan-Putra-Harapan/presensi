<?php

namespace App\Services\Presensi;

use App\Enums\KeadaanSesi;
use App\Enums\Kehadiran;
use App\Exceptions\AksiDitolak;
use App\Models\KoreksiKehadiran;
use App\Models\SesiPresensi;
use App\Models\User;
use App\Services\Akses\CakupanPetugas;
use App\Support\Hasil;
use Carbon\CarbonImmutable;

/**
 * Koreksi langsung kehadiran oleh petugas (PLAN 5.7): HP mati / GPS gagal padahal hadir, atau
 * pembetulan status. Alasan wajib, nama petugas dicatat. Hak akses & batas H+n di CakupanPetugas:
 * admin/sdm tanpa batas, penyetuju unit untuk unitnya s.d. H+2. Koreksi tidak masuk tabel presensi.
 */
final class LayananKoreksi
{
    public function __construct(
        private readonly JadwalSesi $jadwal,
        private readonly CakupanPetugas $cakupan,
    ) {}

    /**
     * Buat atau ganti koreksi (satu koreksi per pegawai, sesi, tanggal).
     *
     * @param  array<string, mixed>  $data  hasil KoreksiKehadiranRequest
     * @return Hasil<KoreksiKehadiran>
     */
    public function simpan(User $petugas, array $data): Hasil
    {
        $target = User::query()->findOrFail((int) $data['user_id']);
        $sesi = SesiPresensi::query()->findOrFail((int) $data['sesi_presensi_id']);
        $tanggal = self::tanggal((string) $data['tanggal']);

        $this->cakupan->pastikanBolehKoreksi($petugas, $target, $tanggal);
        $this->pastikanSesiWajib($target, $sesi, $tanggal);

        $status = Kehadiran::from((string) $data['status']);
        $koreksi = KoreksiKehadiran::query()->updateOrCreate(
            ['user_id' => $target->id, 'sesi_presensi_id' => $sesi->id, 'tanggal' => $tanggal->format('Y-m-d')],
            [
                'status' => $status,
                'jam' => self::jam($data['jam'] ?? null),
                'alasan' => trim((string) $data['alasan']),
                'dicatat_oleh' => $petugas->id,
            ],
        );

        return new Hasil(
            "Kehadiran {$target->name} di {$sesi->nama} ({$tanggal->translatedFormat('j M')}) dikoreksi menjadi {$status->label()}.",
            $koreksi->load('pencatat:id,name'),
        );
    }

    /**
     * Catat koreksi hasil pengajuan koreksi pegawai yang disetujui (status hadir, manual). Hak akses
     * sudah diperiksa sebagai hak menyetujui, jadi di sini tidak memakai batas koreksi langsung.
     */
    public function dariPengajuan(User $pemroses, User $pemohon, SesiPresensi $sesi, CarbonImmutable $tanggal, ?string $jam, string $alasan): KoreksiKehadiran
    {
        return KoreksiKehadiran::query()->updateOrCreate(
            ['user_id' => $pemohon->id, 'sesi_presensi_id' => $sesi->id, 'tanggal' => $tanggal->format('Y-m-d')],
            ['status' => Kehadiran::Hadir, 'jam' => $jam, 'alasan' => $alasan, 'dicatat_oleh' => $pemroses->id],
        );
    }

    /** @return Hasil<null> */
    public function hapus(User $petugas, KoreksiKehadiran $koreksi): Hasil
    {
        $koreksi->loadMissing(['user', 'sesi']);
        $this->cakupan->pastikanBolehKoreksi($petugas, $koreksi->user, $koreksi->tanggal);
        $koreksi->delete();

        return new Hasil("Koreksi kehadiran {$koreksi->user->name} di {$koreksi->sesi->nama} dihapus. Status kembali dihitung otomatis.");
    }

    /** @throws AksiDitolak */
    public function pastikanSesiWajib(User $target, SesiPresensi $sesi, CarbonImmutable $tanggal): void
    {
        if (! $this->jadwal->untuk($target, $tanggal)->contains('id', $sesi->id)) {
            throw new AksiDitolak("{$sesi->nama} tidak wajib untuk {$target->name} pada {$tanggal->translatedFormat('j F Y')}.", 422);
        }
        if ($tanggal->isToday() && $sesi->keadaan(now()) === KeadaanSesi::BelumDibuka) {
            throw new AksiDitolak("{$sesi->nama} hari ini belum dibuka.", 422);
        }
    }

    public static function tanggal(string $nilai): CarbonImmutable
    {
        $tanggal = CarbonImmutable::createFromFormat('!Y-m-d', $nilai, now()->getTimezone());
        if (! $tanggal instanceof CarbonImmutable) {
            throw new AksiDitolak('Tanggal tidak valid.', 422);
        }

        return $tanggal;
    }

    /** "07:05" → "07:05:00"; kosong → null. */
    public static function jam(mixed $nilai): ?string
    {
        if (! is_string($nilai) || preg_match('/^(\d{1,2})[:.](\d{2})/', trim($nilai), $m) !== 1) {
            return null;
        }

        return sprintf('%02d:%s:00', (int) $m[1], $m[2]);
    }
}
