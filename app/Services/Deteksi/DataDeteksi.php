<?php

namespace App\Services\Deteksi;

use App\Enums\JenisDeteksi;
use App\Enums\LabelDeteksi;
use App\Models\DeteksiAnomali;
use App\Models\Gedung;
use App\Models\IndikasiTitipAbsen;
use App\Models\Presensi;
use App\Models\RiwayatDeteksi;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Data halaman Deteksi (PLAN SiBoard 4.10): anomali fake GPS, titip absen, riwayat batch.
 * Satu minggu berisi paling banyak sejumlah pegawai, jadi dikirim utuh; filter di klien.
 */
final class DataDeteksi
{
    private const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    public static function labelMinggu(CarbonImmutable $senin): string
    {
        $minggu = $senin->addDays(6);
        $awal = $senin->month === $minggu->month ? (string) $senin->day : $senin->day.' '.self::BULAN[$senin->month - 1];

        return "{$awal}–{$minggu->day} ".self::BULAN[$minggu->month - 1]." {$minggu->year}";
    }

    /**
     * Minggu yang bisa dipilih: yang pernah diproses + 8 minggu terakhir (terbaru dulu).
     *
     * @return list<array{value: string, label: string}>
     */
    public function opsiMinggu(): array
    {
        $diproses = RiwayatDeteksi::query()->distinct()->orderByDesc('minggu_mulai')->limit(52)->pluck('minggu_mulai')
            ->map(fn ($m) => CarbonImmutable::parse($m)->format('Y-m-d'));
        $terakhir = collect(range(0, 8))->map(fn (int $i) => DeteksiMingguan::senin()->subWeeks($i)->format('Y-m-d'));

        return array_values($diproses->merge($terakhir)->unique()->sortDesc()
            ->map(fn (string $m) => ['value' => $m, 'label' => self::labelMinggu(CarbonImmutable::parse($m))])
            ->all());
    }

    /** Minggu bawaan: minggu terakhir yang punya hasil deteksi, selain itu minggu lalu. */
    public function mingguBawaan(): CarbonImmutable
    {
        $terakhir = DeteksiAnomali::query()->max('minggu_mulai') ?? IndikasiTitipAbsen::query()->max('minggu_mulai');

        return is_string($terakhir) ? CarbonImmutable::parse($terakhir) : DeteksiMingguan::mingguLalu();
    }

    /**
     * Riwayat batch terakhir per jenis untuk minggu itu.
     *
     * @return array<string, array<string, mixed>|null>
     */
    public function statusMinggu(CarbonImmutable $senin): array
    {
        $hasil = [];
        foreach (JenisDeteksi::cases() as $jenis) {
            $r = RiwayatDeteksi::query()->where('jenis', $jenis)->whereDate('minggu_mulai', $senin)->latest('id')->first();
            $hasil[$jenis->value] = $r === null ? null : $this->riwayat($r);
        }

        return $hasil;
    }

    /** @return array<string, mixed> */
    public function riwayat(RiwayatDeteksi $r): array
    {
        return [
            'id' => $r->id,
            'jenis' => $r->jenis->value,
            'jenis_label' => $r->jenis->label(),
            'minggu_mulai' => $r->minggu_mulai->format('Y-m-d'),
            'minggu_label' => self::labelMinggu($r->minggu_mulai),
            'status' => $r->status->value,
            'status_label' => $r->status->label(),
            'pemicu' => $r->pemicu,
            'dipicu_oleh' => $r->pemicuPengguna?->name,
            'jumlah_presensi' => $r->jumlah_presensi,
            'jumlah_diproses' => $r->jumlah_diproses,
            'jumlah_anomali' => $r->jumlah_anomali,
            'jumlah_data_kurang' => $r->jumlah_data_kurang,
            'model_versi' => $r->model_versi,
            'pesan' => $r->pesan,
            'mulai_at' => $r->mulai_at->toIso8601String(),
            'durasi_ms' => $r->durasiMs(),
        ];
    }

    /** @return array<string, mixed> */
    public function anomali(CarbonImmutable $senin): array
    {
        $baris = DeteksiAnomali::query()
            ->with('user.unit')
            ->whereDate('minggu_mulai', $senin)
            ->get()
            ->sortBy([fn (DeteksiAnomali $a, DeteksiAnomali $b) => $this->urutLabel($a) <=> $this->urutLabel($b), fn ($a, $b) => ($b->skor ?? -1) <=> ($a->skor ?? -1)])
            ->values();

        return [
            'minggu' => $senin->format('Y-m-d'),
            'minggu_label' => self::labelMinggu($senin),
            'ringkasan' => [
                'diproses' => $baris->count(),
                'anomali' => $baris->where('label', LabelDeteksi::Anomali)->count(),
                'data_kurang' => $baris->where('label', LabelDeteksi::DataKurang)->count(),
                'perlu_ditinjau' => $baris->filter(fn (DeteksiAnomali $d) => $d->perlu_ditinjau && $d->tinjauan === null)->count(),
                'sudah_ditinjau' => $baris->whereNotNull('tinjauan')->count(),
            ],
            'ambang' => $baris->whereNotNull('ambang')->first()?->ambang,
            'model_versi' => $baris->first()?->model_versi,
            'baris' => $baris->map(fn (DeteksiAnomali $d) => $this->barisAnomali($d))->all(),
            'status' => $this->statusMinggu($senin),
        ];
    }

    /** @return array<string, mixed> */
    public function detailAnomali(DeteksiAnomali $d): array
    {
        $d->loadMissing(['user.unit', 'peninjau']);
        $senin = $d->minggu_mulai;
        $presensi = Presensi::query()
            ->with(['sesi:id,nama', 'gedung:id,nama'])
            ->where('user_id', $d->user_id)
            ->whereBetween('tanggal', [$senin->format('Y-m-d'), $senin->addDays(6)->format('Y-m-d')])
            ->orderBy('waktu')
            ->get();

        $riwayat = DeteksiAnomali::query()
            ->where('user_id', $d->user_id)
            ->whereDate('minggu_mulai', '<=', $senin)
            ->orderByDesc('minggu_mulai')
            ->limit(12)
            ->get()
            ->reverse()
            ->values()
            ->map(fn (DeteksiAnomali $r) => [
                'id' => $r->id,
                'minggu_mulai' => $r->minggu_mulai->format('Y-m-d'),
                'minggu_label' => self::labelMinggu($r->minggu_mulai),
                'f_lat' => $r->f_lat,
                'f_lon' => $r->f_lon,
                'simpangan_m' => $r->simpangan_m,
                'skor' => $r->skor,
                'ambang' => $r->ambang,
                'label' => $r->label->value,
            ]);

        return [
            'deteksi' => [
                ...$this->barisAnomali($d),
                'minggu_mulai' => $senin->format('Y-m-d'),
                'minggu_label' => self::labelMinggu($senin),
                'eps' => $d->eps,
                'model_versi' => $d->model_versi,
                'catatan_tinjauan' => $d->catatan_tinjauan,
                'peninjau' => $d->peninjau?->name,
                'ditinjau_at' => $d->ditinjau_at?->toIso8601String(),
            ],
            'presensi' => $presensi->map(fn (Presensi $p) => $this->presensi($p))->all(),
            'area' => $this->area($presensi),
            'riwayat' => $riwayat->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function titipAbsen(CarbonImmutable $senin): array
    {
        $baris = IndikasiTitipAbsen::query()
            ->with(['userA.unit', 'userB.unit', 'presensiA.sesi:id,nama', 'presensiB.sesi:id,nama', 'presensiA.gedung:id,nama'])
            ->whereDate('minggu_mulai', $senin)
            ->orderBy('tanggal')
            ->orderBy('id')
            ->get();

        $frekuensi = $baris->countBy(fn (IndikasiTitipAbsen $i) => $this->kunciPasangan($i));

        return [
            'minggu' => $senin->format('Y-m-d'),
            'minggu_label' => self::labelMinggu($senin),
            'aturan' => [
                'jarak_meter' => (float) config('presensi.deteksi.titip_absen.jarak_meter'),
                'selisih_detik' => (int) config('presensi.deteksi.titip_absen.selisih_detik'),
            ],
            'ringkasan' => [
                'indikasi' => $baris->count(),
                'pasangan' => $frekuensi->count(),
                'berulang' => $frekuensi->filter(fn (int $n) => $n > 1)->count(),
                'sudah_ditinjau' => $baris->whereNotNull('tinjauan')->count(),
            ],
            'baris' => $baris
                ->sortByDesc(fn (IndikasiTitipAbsen $i) => $frekuensi[$this->kunciPasangan($i)])
                ->values()
                ->map(fn (IndikasiTitipAbsen $i) => $this->barisTitip($i, (int) $frekuensi[$this->kunciPasangan($i)]))
                ->all(),
            'status' => $this->statusMinggu($senin),
        ];
    }

    /** @return array<string, mixed> */
    public function detailTitipAbsen(IndikasiTitipAbsen $i): array
    {
        $i->loadMissing(['userA.unit', 'userB.unit', 'presensiA.sesi', 'presensiB.sesi', 'presensiA.gedung', 'presensiB.gedung', 'peninjau']);
        $sepasang = IndikasiTitipAbsen::query()
            ->whereDate('minggu_mulai', '>=', $i->minggu_mulai->subWeeks(7))
            ->where(fn ($q) => $q->where(['user_a_id' => $i->user_a_id, 'user_b_id' => $i->user_b_id])
                ->orWhere(fn ($q) => $q->where(['user_a_id' => $i->user_b_id, 'user_b_id' => $i->user_a_id])))
            ->orderBy('tanggal')
            ->get(['id', 'tanggal', 'minggu_mulai', 'jarak_meter', 'selisih_detik', 'tinjauan']);
        $frekuensi = $sepasang->filter(fn (IndikasiTitipAbsen $x) => $x->minggu_mulai->equalTo($i->minggu_mulai))->count();

        return [
            'indikasi' => [
                ...$this->barisTitip($i, $frekuensi),
                'catatan_tinjauan' => $i->catatan_tinjauan,
                'peninjau' => $i->peninjau?->name,
                'ditinjau_at' => $i->ditinjau_at?->toIso8601String(),
            ],
            'presensi' => [$this->presensi($i->presensiA), $this->presensi($i->presensiB)],
            'area' => $this->area(collect([$i->presensiA, $i->presensiB])),
            'kejadian_pasangan' => $sepasang->map(fn (IndikasiTitipAbsen $x) => [
                'id' => $x->id,
                'tanggal' => $x->tanggal->format('Y-m-d'),
                'jarak_meter' => $x->jarak_meter,
                'selisih_detik' => $x->selisih_detik,
                'tinjauan' => $x->tinjauan?->value,
                'ini' => $x->id === $i->id,
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function barisAnomali(DeteksiAnomali $d): array
    {
        return [
            'id' => $d->id,
            'user' => $this->pengguna($d->user),
            'jumlah_presensi' => $d->jumlah_presensi,
            'var_lat' => $d->var_lat,
            'var_lon' => $d->var_lon,
            'f_lat' => $d->f_lat,
            'f_lon' => $d->f_lon,
            'simpangan_m' => $d->simpangan_m,
            'skor' => $d->skor,
            'ambang' => $d->ambang,
            'label' => $d->label->value,
            'label_label' => $d->label->label(),
            'perlu_ditinjau' => $d->perlu_ditinjau,
            'tinjauan' => $d->tinjauan?->value,
            'tinjauan_label' => $d->tinjauan?->label(),
        ];
    }

    /** @return array<string, mixed> */
    private function barisTitip(IndikasiTitipAbsen $i, int $frekuensi): array
    {
        return [
            'id' => $i->id,
            'tanggal' => $i->tanggal->format('Y-m-d'),
            'a' => [...$this->pengguna($i->userA), 'waktu' => $i->presensiA->waktu->toIso8601String(), 'sesi' => $i->presensiA->sesi->nama],
            'b' => [...$this->pengguna($i->userB), 'waktu' => $i->presensiB->waktu->toIso8601String(), 'sesi' => $i->presensiB->sesi->nama],
            'gedung' => $i->presensiA->gedung?->nama,
            'jarak_meter' => $i->jarak_meter,
            'selisih_detik' => $i->selisih_detik,
            'frekuensi' => $frekuensi,
            'tinjauan' => $i->tinjauan?->value,
            'tinjauan_label' => $i->tinjauan?->label(),
        ];
    }

    /** @return array{id: int, name: string, nomor_induk: string|null, unit: string|null, kategori: string|null} */
    private function pengguna(User $u): array
    {
        return [
            'id' => $u->id,
            'name' => $u->name,
            'nomor_induk' => $u->nomor_induk,
            'unit' => $u->unit?->kode,
            'kategori' => $u->kategori?->label(),
        ];
    }

    /** @return array<string, mixed> */
    private function presensi(Presensi $p): array
    {
        return [
            'id' => $p->id,
            'tanggal' => $p->tanggal->format('Y-m-d'),
            'waktu' => $p->waktu->toIso8601String(),
            'sesi' => $p->sesi->nama,
            'gedung' => $p->gedung?->nama,
            'latitude' => $p->latitude,
            'longitude' => $p->longitude,
            'akurasi' => $p->akurasi,
            'status' => $p->status->value,
            'status_label' => $p->status->label(),
            'user_agent' => $p->user_agent,
        ];
    }

    /**
     * Poligon gedung yang dipakai presensi itu.
     *
     * @param  Collection<int, Presensi>  $presensi
     * @return list<array{id: int, nama: string, poligon: list<array{0: float, 1: float}>}>
     */
    private function area(Collection $presensi): array
    {
        $ids = $presensi->pluck('gedung_id')->filter()->unique()->values()->all();

        return array_values(Gedung::query()->whereKey($ids)->get()
            ->filter(fn (Gedung $g) => $g->punyaArea())
            ->map(fn (Gedung $g) => ['id' => $g->id, 'nama' => $g->nama, 'poligon' => $g->poligon ?? []])
            ->all());
    }

    private function kunciPasangan(IndikasiTitipAbsen $i): string
    {
        return min($i->user_a_id, $i->user_b_id).'-'.max($i->user_a_id, $i->user_b_id);
    }

    private function urutLabel(DeteksiAnomali $d): int
    {
        return match ($d->label) {
            LabelDeteksi::Anomali => 0,
            LabelDeteksi::Normal => $d->perlu_ditinjau && $d->tinjauan === null ? 1 : 2,
            LabelDeteksi::DataKurang => 3,
        };
    }
}
