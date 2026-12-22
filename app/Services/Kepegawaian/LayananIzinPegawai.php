<?php

namespace App\Services\Kepegawaian;

use App\Enums\JenisIzin;
use App\Enums\StatusPengajuan;
use App\Exceptions\AksiDitolak;
use App\Models\IzinPegawai;
use App\Models\JenisCuti;
use App\Models\User;
use App\Services\Akses\CakupanPetugas;
use App\Services\Cuti\HitungHariCuti;
use App\Services\Cuti\SumberKuotaCuti;
use App\Services\Persetujuan\PenentuPenyetuju;
use App\Support\Hasil;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Izin, sakit, cuti, dan dinas luar pegawai (PLAN 5.4): ajukan, ubah & batalkan selama diajukan, dinas
 * luar massal, dan bukti. Persetujuan ada di AlurIzinPegawai. Status kehadiran tidak disimpan di sini:
 * StatusKehadiran membaca izin yang disetujui.
 *
 * Rentang: izin/sakit/dinas luar berupa tanggal + jam (kosong = sehari penuh); cuti selalu hari penuh.
 * `selesai` eksklusif. Izin susulan paling lambat H+n (PRESENSI_BATAS_KOREKSI_HARI).
 */
final class LayananIzinPegawai
{
    public const DISK = 'local';

    public const FOLDER_BUKTI = 'bukti/izin';

    public function __construct(
        private readonly SumberKuotaCuti $kuota,
        private readonly CakupanPetugas $cakupan,
        private readonly PenentuPenyetuju $penyetuju,
    ) {}

    /**
     * Pengajuan milik pegawai, terbaru dulu.
     *
     * @return list<array<string, mixed>>
     */
    public function milik(User $pegawai): array
    {
        return array_values(IzinPegawai::query()
            ->with(['jenisCuti:id,nama', 'pemroses:id,name', 'pembuat:id,name'])
            ->where('user_id', $pegawai->id)
            ->orderByDesc('mulai')
            ->limit(100)
            ->get()
            ->map(function (IzinPegawai $i) use ($pegawai) {
                $data = self::ringkas($i);
                if ($i->status === StatusPengajuan::Diajukan) {
                    $p = $this->penyetuju->penyetujuUntuk($pegawai, $i->mulai);
                    $data['penyetuju'] = $p['penyetuju']->pluck('name')->take(5)->values()->all();
                }

                return $data;
            })
            ->all());
    }

    /**
     * @param  array<string, mixed>  $data  hasil IzinPegawaiRequest
     * @return Hasil<IzinPegawai>
     */
    public function ajukan(User $pegawai, array $data, ?UploadedFile $bukti = null): Hasil
    {
        if (! $pegawai->wajibPresensi()) {
            throw AksiDitolak::terlarang('Pengajuan izin & cuti hanya untuk pegawai yang wajib presensi.');
        }

        $jenis = JenisIzin::from((string) $data['jenis']);
        $jenisCuti = $this->jenisCuti($jenis, $data);
        [$mulai, $selesai] = self::rentang($jenis, $data);

        $this->pastikanRentangBoleh($pegawai, $mulai, $selesai, null);
        $this->pastikanBukti($jenis, $jenisCuti, $bukti, null);
        $rincian = $jenisCuti === null ? null : $this->kuota->periksa($pegawai, $jenisCuti, $mulai, $selesai->subSecond());

        $izin = IzinPegawai::query()->create([
            'user_id' => $pegawai->id,
            'jenis' => $jenis,
            'jenis_cuti_id' => $jenisCuti?->id,
            'mulai' => $mulai,
            'selesai' => $selesai,
            'jumlah_hari' => $rincian === null ? null : HitungHariCuti::total($rincian),
            'rincian_hari' => $rincian,
            'alasan' => trim((string) $data['alasan']),
            'bukti_path' => $bukti === null ? null : $this->simpanBukti($bukti),
            'status' => StatusPengajuan::Diajukan,
        ]);

        $hari = $izin->jumlah_hari === null ? '' : " ({$izin->jumlah_hari} {$this->satuan($jenisCuti)})";

        return new Hasil("Pengajuan {$this->nama($izin, $jenisCuti)} {$izin->labelRentang()}{$hari} dikirim. Status kehadiran berubah setelah disetujui.", $izin);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Hasil<IzinPegawai>
     */
    public function ubah(User $pegawai, IzinPegawai $izin, array $data, ?UploadedFile $bukti = null): Hasil
    {
        $this->pastikanMilikDiajukan($pegawai, $izin, 'diubah');

        $jenis = JenisIzin::from((string) $data['jenis']);
        $jenisCuti = $this->jenisCuti($jenis, $data);
        [$mulai, $selesai] = self::rentang($jenis, $data);

        $this->pastikanRentangBoleh($pegawai, $mulai, $selesai, $izin);
        $this->pastikanBukti($jenis, $jenisCuti, $bukti, $izin->bukti_path);
        $rincian = $jenisCuti === null ? null : $this->kuota->periksa($pegawai, $jenisCuti, $mulai, $selesai->subSecond(), $izin);

        $lama = $izin->bukti_path;
        $izin->update([
            'jenis' => $jenis,
            'jenis_cuti_id' => $jenisCuti?->id,
            'mulai' => $mulai,
            'selesai' => $selesai,
            'jumlah_hari' => $rincian === null ? null : HitungHariCuti::total($rincian),
            'rincian_hari' => $rincian,
            'alasan' => trim((string) $data['alasan']),
            'bukti_path' => $bukti === null ? $lama : $this->simpanBukti($bukti),
        ]);
        if ($bukti !== null && $lama !== null) {
            $this->hapusBuktiBilaTakDipakai($lama);
        }

        return new Hasil("Pengajuan {$this->nama($izin, $jenisCuti)} diperbarui.", $izin);
    }

    /** @return Hasil<IzinPegawai> */
    public function batalkan(User $pegawai, IzinPegawai $izin): Hasil
    {
        $this->pastikanMilikDiajukan($pegawai, $izin, 'dibatalkan');
        $izin->update(['status' => StatusPengajuan::Dibatalkan, 'diproses_at' => now()]);

        return new Hasil("Pengajuan {$this->nama($izin, $izin->jenisCuti)} {$izin->labelRentang()} dibatalkan.", $izin);
    }

    /**
     * Dinas luar massal untuk satu surat tugas (admin, sdm, penyetuju unit). Pegawai lain langsung
     * disetujui oleh pembuatnya; bila pembuat ikut berdinas, pengajuannya sendiri tetap menunggu
     * penyetuju lain (tidak ada yang menyetujui pengajuannya sendiri).
     *
     * @param  array<string, mixed>  $data  hasil DinasMassalRequest
     * @return Hasil<list<IzinPegawai>>
     */
    public function dinasMassal(User $petugas, array $data, ?UploadedFile $bukti = null): Hasil
    {
        if (! $this->cakupan->pengelola($petugas) && $this->penyetuju->unitYangDisetujui($petugas) === []) {
            throw AksiDitolak::terlarang('Dinas luar massal hanya untuk admin, bagian SDM, dan penyetuju unit.');
        }

        /** @var array<mixed> $idPegawai */
        $idPegawai = $data['user_ids'];
        $pegawai = User::query()->pegawai()->whereKey(array_map('intval', $idPegawai))->orderBy('name')->get();
        [$mulai, $selesai] = self::rentang(JenisIzin::DinasLuar, $data);

        $diluar = [];
        $bentrok = [];
        foreach ($pegawai as $u) {
            if (! $u->wajibPresensi() || ($u->id !== $petugas->id && ! $this->cakupan->bolehMenyetujui($petugas, $u, $mulai))) {
                $diluar[] = $u->name;

                continue;
            }
            if ($this->tumpangTindih($u, $mulai, $selesai, null) !== null) {
                $bentrok[] = $u->name;
            }
        }
        if ($diluar !== []) {
            throw AksiDitolak::terlarang('Di luar cakupan Anda: '.implode(', ', $diluar).'.');
        }
        if ($bentrok !== []) {
            throw new AksiDitolak('Sudah punya izin/cuti/dinas pada rentang itu: '.implode(', ', $bentrok).'.', 422);
        }
        $this->pastikanBukti(JenisIzin::DinasLuar, null, $bukti, null);

        $path = $bukti === null ? null : $this->simpanBukti($bukti);
        $kelompok = (string) Str::uuid();
        $alasan = trim((string) $data['alasan']);

        $dibuat = DB::transaction(function () use ($pegawai, $petugas, $mulai, $selesai, $alasan, $path, $kelompok) {
            $hasil = [];
            foreach ($pegawai as $u) {
                $sendiri = $u->id === $petugas->id;
                $hasil[] = IzinPegawai::query()->create([
                    'user_id' => $u->id,
                    'jenis' => JenisIzin::DinasLuar,
                    'mulai' => $mulai,
                    'selesai' => $selesai,
                    'alasan' => $alasan,
                    'bukti_path' => $path,
                    'status' => $sendiri ? StatusPengajuan::Diajukan : StatusPengajuan::Disetujui,
                    'kelompok' => $kelompok,
                    'dibuat_oleh' => $petugas->id,
                    'diproses_oleh' => $sendiri ? null : $petugas->id,
                    'diproses_at' => $sendiri ? null : now(),
                    'catatan_proses' => $sendiri ? null : 'Dinas luar massal (surat tugas)',
                ]);
            }

            return $hasil;
        });

        $label = $dibuat === [] ? '' : $dibuat[0]->labelRentang();
        $menunggu = collect($dibuat)->contains(fn (IzinPegawai $i) => $i->status === StatusPengajuan::Diajukan)
            ? ' Dinas luar Anda sendiri menunggu persetujuan penyetuju lain.'
            : '';

        return new Hasil('Dinas luar '.count($dibuat)." pegawai {$label} dicatat.{$menunggu}", $dibuat);
    }

    /** Yang boleh melihat bukti: pemilik, penyetujunya, pengelola, dan petugas yang melihat unitnya. */
    public function bolehLihat(User $u, IzinPegawai $izin): bool
    {
        $izin->loadMissing('user');

        return $u->id === $izin->user_id
            || $this->cakupan->pengelola($u)
            || $this->cakupan->bolehMenyetujui($u, $izin->user, $izin->mulai)
            || $this->cakupan->bolehMelihatUnit($u, $izin->user->unit_id);
    }

    /** Path bukti di disk lokal; 403/404 bila tidak boleh/tidak ada. */
    public function bukti(User $u, IzinPegawai $izin): string
    {
        if (! $this->bolehLihat($u, $izin)) {
            throw AksiDitolak::terlarang();
        }
        if ($izin->bukti_path === null || ! Storage::disk(self::DISK)->exists($izin->bukti_path)) {
            throw new AksiDitolak('Bukti tidak ditemukan.', 404);
        }

        return $izin->bukti_path;
    }

    /**
     * Bentuk ringkas untuk daftar (halaman Izin & Cuti, Persetujuan, API).
     *
     * @return array<string, mixed>
     */
    public static function ringkas(IzinPegawai $i): array
    {
        return [
            'id' => $i->id,
            'jenis' => $i->jenis->value,
            'jenis_label' => $i->jenis->label(),
            'jenis_cuti_id' => $i->jenis_cuti_id,
            'jenis_cuti' => $i->jenisCuti?->nama,
            'mulai' => $i->mulai->format('Y-m-d H:i'),
            'selesai' => $i->selesai->format('Y-m-d H:i'),
            'tanggal_mulai' => $i->mulai->format('Y-m-d'),
            'tanggal_selesai' => $i->tanggalTerakhir()->format('Y-m-d'),
            'jam_mulai' => $i->mulai->format('H:i') === '00:00' ? null : $i->mulai->format('H:i'),
            'jam_selesai' => $i->selesai->format('H:i') === '00:00' ? null : $i->selesai->format('H:i'),
            'rentang' => $i->labelRentang(),
            'jumlah_hari' => $i->jumlah_hari,
            'alasan' => $i->alasan,
            'ada_bukti' => $i->bukti_path !== null,
            'status' => $i->status->value,
            'status_label' => $i->status->label(),
            'massal' => $i->kelompok !== null,
            'dibuat_oleh' => $i->pembuat?->name,
            'diproses_oleh' => $i->pemroses?->name,
            'diproses_at' => $i->diproses_at?->toIso8601String(),
            'catatan_proses' => $i->catatan_proses,
            'diajukan_at' => $i->created_at?->toIso8601String(),
        ];
    }

    /**
     * [mulai, selesai) dari data form. Cuti & izin tanpa jam: hari penuh (selesai = 00.00 hari berikutnya).
     *
     * @param  array<string, mixed>  $data
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function rentang(JenisIzin $jenis, array $data): array
    {
        $tz = now()->getTimezone();
        $tanggalMulai = CarbonImmutable::createFromFormat('!Y-m-d', (string) $data['tanggal_mulai'], $tz);
        $tanggalSelesai = CarbonImmutable::createFromFormat('!Y-m-d', (string) ($data['tanggal_selesai'] ?? $data['tanggal_mulai']), $tz);
        if (! $tanggalMulai instanceof CarbonImmutable || ! $tanggalSelesai instanceof CarbonImmutable) {
            throw new AksiDitolak('Tanggal tidak valid.', 422);
        }

        $jamMulai = $jenis->hariPenuh() ? null : self::jam($data['jam_mulai'] ?? null);
        $jamSelesai = $jenis->hariPenuh() ? null : self::jam($data['jam_selesai'] ?? null);

        $mulai = $jamMulai === null ? $tanggalMulai : $tanggalMulai->setTimeFromTimeString($jamMulai);
        $selesai = $jamSelesai === null ? $tanggalSelesai->addDay() : $tanggalSelesai->setTimeFromTimeString($jamSelesai);

        if ($selesai->lessThanOrEqualTo($mulai)) {
            throw new AksiDitolak('Waktu selesai harus setelah waktu mulai.', 422);
        }
        if ($mulai->diffInDays($selesai) > 120) {
            throw new AksiDitolak('Satu pengajuan paling lama 120 hari. Pecah menjadi beberapa pengajuan.', 422);
        }

        return [$mulai, $selesai];
    }

    private static function jam(mixed $nilai): ?string
    {
        return is_string($nilai) && preg_match('/^(\d{1,2})[:.](\d{2})/', trim($nilai), $m) === 1
            ? sprintf('%02d:%s', (int) $m[1], $m[2])
            : null;
    }

    /** @param  array<string, mixed>  $data */
    private function jenisCuti(JenisIzin $jenis, array $data): ?JenisCuti
    {
        if ($jenis !== JenisIzin::Cuti) {
            return null;
        }

        $id = $data['jenis_cuti_id'] ?? null;
        $jenisCuti = is_numeric($id) ? JenisCuti::query()->find((int) $id) : null;
        if ($jenisCuti === null) {
            throw new AksiDitolak('Pilih jenis cuti.', 422);
        }

        return $jenisCuti;
    }

    private function pastikanRentangBoleh(User $pegawai, CarbonImmutable $mulai, CarbonImmutable $selesai, ?IzinPegawai $kecuali): void
    {
        $batas = CakupanPetugas::batasTanggal();
        if ($mulai->lessThan($batas)) {
            throw new AksiDitolak('Pengajuan susulan paling lambat H+'.CakupanPetugas::batasHari().' (mulai '.$batas->translatedFormat('j F Y').' atau setelahnya). Untuk tanggal sebelumnya, hubungi bagian SDM.', 422);
        }

        $lain = $this->tumpangTindih($pegawai, $mulai, $selesai, $kecuali);
        if ($lain !== null) {
            throw new AksiDitolak("Sudah ada pengajuan {$this->nama($lain, $lain->jenisCuti)} {$lain->labelRentang()} ({$lain->status->label()}) yang beririsan dengan rentang ini.", 422);
        }
    }

    private function tumpangTindih(User $pegawai, CarbonImmutable $mulai, CarbonImmutable $selesai, ?IzinPegawai $kecuali): ?IzinPegawai
    {
        return IzinPegawai::query()
            ->with('jenisCuti:id,nama')
            ->where('user_id', $pegawai->id)
            ->whereIn('status', [StatusPengajuan::Diajukan->value, StatusPengajuan::Disetujui->value])
            ->when($kecuali !== null, fn ($q) => $q->whereKeyNot($kecuali?->id))
            ->where('mulai', '<', $selesai)
            ->where('selesai', '>', $mulai)
            ->first();
    }

    private function pastikanBukti(JenisIzin $jenis, ?JenisCuti $jenisCuti, ?UploadedFile $bukti, ?string $sudahAda): void
    {
        $wajib = $jenis === JenisIzin::Cuti ? (bool) $jenisCuti?->wajib_bukti : true;
        if ($wajib && $bukti === null && $sudahAda === null) {
            $contoh = match ($jenis) {
                JenisIzin::Sakit => 'surat dokter atau foto',
                JenisIzin::DinasLuar => 'surat tugas',
                default => 'surat atau foto pendukung',
            };
            throw new AksiDitolak("Bukti wajib dilampirkan ({$contoh}).", 422);
        }
    }

    private function pastikanMilikDiajukan(User $pegawai, IzinPegawai $izin, string $aksi): void
    {
        if ($izin->user_id !== $pegawai->id) {
            throw AksiDitolak::terlarang('Ini bukan pengajuan Anda.');
        }
        if ($izin->status !== StatusPengajuan::Diajukan) {
            throw new AksiDitolak("Pengajuan yang sudah {$izin->status->label()} tidak bisa {$aksi}.");
        }
    }

    private function simpanBukti(UploadedFile $file): string
    {
        $path = $file->store(self::FOLDER_BUKTI, self::DISK);
        if ($path === false) {
            throw new AksiDitolak('Bukti gagal disimpan. Coba lagi.', 500);
        }

        return $path;
    }

    /** Bukti dinas massal dipakai bersama; hanya dihapus bila tidak dirujuk pengajuan lain. */
    private function hapusBuktiBilaTakDipakai(string $path): void
    {
        if (! IzinPegawai::query()->where('bukti_path', $path)->exists()) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    private function nama(IzinPegawai $izin, ?JenisCuti $jenisCuti): string
    {
        return mb_strtolower($jenisCuti->nama ?? $izin->jenis->label());
    }

    private function satuan(?JenisCuti $jenisCuti): string
    {
        return $jenisCuti === null ? 'hari' : mb_strtolower($jenisCuti->satuan->label());
    }
}
