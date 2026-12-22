<?php

namespace App\Http\Controllers\Web;

use App\Enums\HasilTinjauan;
use App\Enums\StatusSinkronisasi;
use App\Models\DeteksiAnomali;
use App\Models\IndikasiTitipAbsen;
use App\Models\RiwayatDeteksi;
use App\Services\Deteksi\DataDeteksi;
use App\Services\Deteksi\DeteksiMingguan;
use App\Services\Deteksi\DeteksiSedangBerjalan;
use App\Services\Deteksi\KlienMl;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/**
 * Deteksi anomali presensi (sprint ML, PLAN SiBoard 4.10): hasil isolation forest per pegawai-minggu,
 * indikasi titip absen, riwayat batch, dan tinjauan admin. Hanya admin & sdm (gate deteksi-anomali).
 * Hasil deteksi adalah tanda untuk ditinjau, bukan keputusan: kehadiran pegawai tidak berubah.
 */
class DeteksiController extends WebController
{
    public function __construct(private readonly DataDeteksi $data) {}

    public function anomali(Request $request, KlienMl $ml): Response
    {
        $senin = $this->minggu($request);

        return Inertia::render('Deteksi/Anomali', [
            'data' => fn () => $this->data->anomali($senin),
            'opsiMinggu' => fn () => $this->data->opsiMinggu(),
            'opsiTinjauan' => HasilTinjauan::options(),
            // Status ml-service (GET /health, maks. 3 detik) dimuat setelah halaman tampil.
            'ml' => Inertia::defer(fn () => ['url' => $ml->url(), 'sehat' => $ml->kesehatan()]),
        ]);
    }

    public function detailAnomali(DeteksiAnomali $deteksi): Response
    {
        return Inertia::render('Deteksi/AnomaliDetail', [
            ...$this->data->detailAnomali($deteksi),
            'opsiTinjauan' => HasilTinjauan::options(),
            'peta' => config('presensi.peta'),
        ]);
    }

    public function tinjauAnomali(Request $request, DeteksiAnomali $deteksi): RedirectResponse
    {
        $deteksi->fill($this->tinjauan($request))->save();

        return $this->berhasil("Tinjauan {$deteksi->user->name} disimpan.");
    }

    public function titipAbsen(Request $request): Response
    {
        $senin = $this->minggu($request);

        return Inertia::render('Deteksi/TitipAbsen', [
            'data' => fn () => $this->data->titipAbsen($senin),
            'opsiMinggu' => fn () => $this->data->opsiMinggu(),
        ]);
    }

    public function detailTitipAbsen(IndikasiTitipAbsen $indikasi): Response
    {
        return Inertia::render('Deteksi/TitipAbsenDetail', [
            ...$this->data->detailTitipAbsen($indikasi),
            'opsiTinjauan' => HasilTinjauan::options(),
            'peta' => config('presensi.peta'),
        ]);
    }

    public function tinjauTitipAbsen(Request $request, IndikasiTitipAbsen $indikasi): RedirectResponse
    {
        $indikasi->fill($this->tinjauan($request))->save();

        return $this->berhasil('Tinjauan titip absen disimpan.');
    }

    public function riwayat(): Response
    {
        $halaman = RiwayatDeteksi::query()->with('pemicuPengguna:id,name')->latest('id')->paginate(25)->withQueryString();

        return Inertia::render('Deteksi/Riwayat', [
            'riwayat' => [
                'data' => collect($halaman->items())->map(fn (RiwayatDeteksi $r) => $this->data->riwayat($r))->all(),
                'meta' => [
                    'current_page' => $halaman->currentPage(),
                    'last_page' => $halaman->lastPage(),
                    'per_page' => $halaman->perPage(),
                    'total' => $halaman->total(),
                    'from' => $halaman->firstItem(),
                    'to' => $halaman->lastItem(),
                ],
            ],
        ]);
    }

    /** Jalankan deteksi satu minggu sekarang (selain jadwal Senin 00.01), mis. setelah model diganti. */
    public function jalankan(Request $request, DeteksiMingguan $deteksi): RedirectResponse
    {
        $data = $request->validate(['minggu' => ['required', 'date_format:Y-m-d']]);

        try {
            $hasil = $deteksi->jalankan(CarbonImmutable::parse($data['minggu']), 'manual', $this->pengguna($request));
        } catch (DeteksiSedangBerjalan|InvalidArgumentException $e) {
            return $this->gagal($e->getMessage());
        }

        $gagal = collect($hasil)->first(fn (RiwayatDeteksi $r) => $r->status !== StatusSinkronisasi::Sukses);
        if ($gagal !== null) {
            return $this->gagal("{$gagal->jenis->label()} gagal: {$gagal->pesan}");
        }

        return $this->berhasil("Deteksi selesai. {$hasil['fake_gps']->pesan} Titip absen: {$hasil['titip_absen']->jumlah_anomali} indikasi.");
    }

    private function minggu(Request $request): CarbonImmutable
    {
        $minggu = $request->query('minggu');

        return is_string($minggu) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $minggu) === 1
            ? DeteksiMingguan::senin($minggu)
            : $this->data->mingguBawaan();
    }

    /** @return array{tinjauan: HasilTinjauan, catatan_tinjauan: string|null, ditinjau_oleh: int, ditinjau_at: CarbonImmutable} */
    private function tinjauan(Request $request): array
    {
        $data = $request->validate([
            'tinjauan' => ['required', Rule::enum(HasilTinjauan::class)],
            'catatan' => ['nullable', 'string', 'max:1000'],
        ], [], ['tinjauan' => 'hasil tinjauan']);

        return [
            'tinjauan' => HasilTinjauan::from($data['tinjauan']),
            'catatan_tinjauan' => isset($data['catatan']) && $data['catatan'] !== '' ? $data['catatan'] : null,
            'ditinjau_oleh' => $this->pengguna($request)->id,
            'ditinjau_at' => CarbonImmutable::now(),
        ];
    }
}
