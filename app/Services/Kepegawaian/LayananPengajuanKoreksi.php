<?php

namespace App\Services\Kepegawaian;

use App\Enums\Kehadiran;
use App\Enums\StatusPengajuan;
use App\Exceptions\AksiDitolak;
use App\Models\PengajuanKoreksi;
use App\Models\SesiPresensi;
use App\Models\User;
use App\Services\Akses\CakupanPetugas;
use App\Services\Persetujuan\PenentuPenyetuju;
use App\Services\Presensi\LayananKoreksi;
use App\Services\Presensi\StatusKehadiran;
use App\Support\Hasil;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Pengajuan koreksi oleh pegawai (PLAN 5.7): lupa presensi atau GPS gagal pada sesi berstatus alpa,
 * paling lambat H+n. Disetujui → koreksi_kehadiran status hadir (manual), dalam satu transaksi. Tabel
 * presensi tidak bertambah, jadi tidak ikut deteksi anomali.
 */
final class LayananPengajuanKoreksi
{
    public const FOLDER_BUKTI = 'bukti/koreksi';

    public function __construct(
        private readonly StatusKehadiran $status,
        private readonly CakupanPetugas $cakupan,
        private readonly LayananKoreksi $koreksi,
        private readonly PenentuPenyetuju $penyetuju,
    ) {}

    /** @return list<array<string, mixed>> */
    public function milik(User $pegawai): array
    {
        return array_values(PengajuanKoreksi::query()
            ->with(['sesi:id,nama,jenis,jam_mulai,jam_selesai', 'pemroses:id,name'])
            ->where('user_id', $pegawai->id)
            ->latest('tanggal')
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(function (PengajuanKoreksi $p) use ($pegawai) {
                $data = self::ringkas($p);
                if ($p->status === StatusPengajuan::Diajukan) {
                    $data['penyetuju'] = $this->penyetuju->penyetujuUntuk($pegawai, $p->tanggal)['penyetuju']->pluck('name')->take(5)->values()->all();
                }

                return $data;
            })
            ->all());
    }

    /**
     * @param  array<string, mixed>  $data  hasil PengajuanKoreksiRequest
     * @return Hasil<PengajuanKoreksi>
     */
    public function ajukan(User $pegawai, array $data, ?UploadedFile $bukti = null): Hasil
    {
        $sesi = SesiPresensi::query()->findOrFail((int) $data['sesi_presensi_id']);
        $tanggal = LayananKoreksi::tanggal((string) $data['tanggal']);

        if ($tanggal->greaterThan(now()->startOfDay())) {
            throw new AksiDitolak('Tanggal itu belum tiba.', 422);
        }
        $batas = CakupanPetugas::batasTanggal();
        if ($tanggal->lessThan($batas)) {
            throw new AksiDitolak('Pengajuan koreksi paling lambat H+'.CakupanPetugas::batasHari().' (sejak '.$batas->translatedFormat('j F Y').'). Untuk tanggal sebelumnya, hubungi bagian SDM.', 422);
        }

        $catatan = collect($this->status->rentang($pegawai, $tanggal, $tanggal))->first(fn ($c) => $c->sesi->id === $sesi->id);
        if ($catatan === null) {
            throw new AksiDitolak("{$sesi->nama} tidak wajib untuk Anda pada {$tanggal->translatedFormat('j F Y')}.", 422);
        }
        if ($catatan->pengajuanKoreksi !== null) {
            throw new AksiDitolak('Pengajuan koreksi untuk sesi ini masih menunggu persetujuan.', 409);
        }
        if ($catatan->status === Kehadiran::Belum) {
            throw new AksiDitolak("{$sesi->nama} masih dibuka. Presensi langsung dari halaman Presensi.", 422);
        }
        if ($catatan->status !== Kehadiran::Alpa) {
            throw new AksiDitolak("Status {$sesi->nama} pada tanggal itu sudah {$catatan->status->label()}, tidak perlu dikoreksi.", 422);
        }

        $p = PengajuanKoreksi::query()->create([
            'user_id' => $pegawai->id,
            'sesi_presensi_id' => $sesi->id,
            'tanggal' => $tanggal->format('Y-m-d'),
            'jam_klaim' => LayananKoreksi::jam($data['jam_klaim'] ?? null),
            'alasan' => trim((string) $data['alasan']),
            'bukti_path' => $bukti?->store(self::FOLDER_BUKTI, LayananIzinPegawai::DISK) ?: null,
            'status' => StatusPengajuan::Diajukan,
        ]);

        return new Hasil("Pengajuan koreksi {$sesi->nama} {$tanggal->translatedFormat('j M')} dikirim ke penyetuju unit Anda.", $p);
    }

    /** @return Hasil<PengajuanKoreksi> */
    public function batalkan(User $pegawai, PengajuanKoreksi $p): Hasil
    {
        if ($p->user_id !== $pegawai->id) {
            throw AksiDitolak::terlarang('Ini bukan pengajuan Anda.');
        }
        if ($p->status !== StatusPengajuan::Diajukan) {
            throw new AksiDitolak("Pengajuan yang sudah {$p->status->label()} tidak bisa dibatalkan.");
        }
        $p->update(['status' => StatusPengajuan::Dibatalkan, 'diproses_at' => now()]);

        return new Hasil('Pengajuan koreksi dibatalkan.', $p);
    }

    /** @return Hasil<PengajuanKoreksi> */
    public function setujui(User $petugas, PengajuanKoreksi $p, ?string $catatan = null): Hasil
    {
        $p->loadMissing(['user', 'sesi']);
        $this->cakupan->pastikanBolehMenyetujui($petugas, $p->user, $p->tanggal);

        DB::transaction(function () use ($petugas, $p, $catatan) {
            $terkini = PengajuanKoreksi::query()->whereKey($p->id)->lockForUpdate()->firstOrFail();
            if ($terkini->status !== StatusPengajuan::Diajukan) {
                throw new AksiDitolak("Pengajuan ini sudah {$terkini->status->label()}.");
            }

            $k = $this->koreksi->dariPengajuan($petugas, $p->user, $p->sesi, $p->tanggal, $p->jam_klaim, 'Pengajuan koreksi: '.$p->alasan);
            $p->update([
                'status' => StatusPengajuan::Disetujui,
                'diproses_oleh' => $petugas->id,
                'diproses_at' => now(),
                'catatan_proses' => $catatan === null || trim($catatan) === '' ? null : trim($catatan),
                'koreksi_kehadiran_id' => $k->id,
            ]);
        });

        return new Hasil("Koreksi {$p->sesi->nama} {$p->user->name} {$p->tanggal->translatedFormat('j M')} disetujui: hadir (manual).", $p->refresh());
    }

    /** @return Hasil<PengajuanKoreksi> */
    public function tolak(User $petugas, PengajuanKoreksi $p, string $catatan): Hasil
    {
        $p->loadMissing(['user', 'sesi']);
        $this->cakupan->pastikanBolehMenyetujui($petugas, $p->user, $p->tanggal);

        DB::transaction(function () use ($petugas, $p, $catatan) {
            $terkini = PengajuanKoreksi::query()->whereKey($p->id)->lockForUpdate()->firstOrFail();
            if ($terkini->status !== StatusPengajuan::Diajukan) {
                throw new AksiDitolak("Pengajuan ini sudah {$terkini->status->label()}.");
            }
            $p->update([
                'status' => StatusPengajuan::Ditolak,
                'diproses_oleh' => $petugas->id,
                'diproses_at' => now(),
                'catatan_proses' => trim($catatan),
            ]);
        });

        return new Hasil("Koreksi {$p->sesi->nama} {$p->user->name} {$p->tanggal->translatedFormat('j M')} ditolak.", $p->refresh());
    }

    public function bukti(User $u, PengajuanKoreksi $p): string
    {
        $p->loadMissing('user');
        $boleh = $u->id === $p->user_id || $this->cakupan->pengelola($u)
            || $this->cakupan->bolehMenyetujui($u, $p->user, $p->tanggal)
            || $this->cakupan->bolehMelihatUnit($u, $p->user->unit_id);
        if (! $boleh) {
            throw AksiDitolak::terlarang();
        }
        if ($p->bukti_path === null || ! Storage::disk(LayananIzinPegawai::DISK)->exists($p->bukti_path)) {
            throw new AksiDitolak('Bukti tidak ditemukan.', 404);
        }

        return $p->bukti_path;
    }

    /** @return array<string, mixed> */
    public static function ringkas(PengajuanKoreksi $p): array
    {
        return [
            'id' => $p->id,
            'tanggal' => $p->tanggal->format('Y-m-d'),
            'tanggal_label' => $p->tanggal->translatedFormat('D, j M Y'),
            'sesi' => $p->sesi->nama,
            'jenis_sesi' => $p->sesi->jenis->label(),
            'jam_klaim' => $p->jam_klaim === null ? null : substr($p->jam_klaim, 0, 5),
            'alasan' => $p->alasan,
            'ada_bukti' => $p->bukti_path !== null,
            'status' => $p->status->value,
            'status_label' => $p->status->label(),
            'diproses_oleh' => $p->pemroses?->name,
            'diproses_at' => $p->diproses_at?->toIso8601String(),
            'catatan_proses' => $p->catatan_proses,
            'diajukan_at' => $p->created_at?->toIso8601String(),
        ];
    }
}
