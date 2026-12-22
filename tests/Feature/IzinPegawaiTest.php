<?php

namespace Tests\Feature;

use App\Enums\JenisIzin;
use App\Enums\Kehadiran;
use App\Enums\StatusPengajuan;
use App\Models\IzinPegawai;
use App\Models\JenisCuti;
use App\Models\PenyetujuUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Presensi\StatusKehadiran;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\DataPresensi;
use Tests\TestCase;

/** Izin, sakit, cuti, dinas luar (PLAN 5.4): G05–G07, susulan H+2, bukti, dinas massal. */
class IzinPegawaiTest extends TestCase
{
    use DataPresensi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->siapkanPresensi('2026-12-07 06:00:00'); // Senin
    }

    /** @param  array<string, mixed>  $data */
    private function ajukan(User $u, array $data): TestResponse
    {
        return $this->masukSebagai($u)->post('/api/v1/izin', [
            'bukti' => UploadedFile::fake()->create('surat.pdf', 50, 'application/pdf'),
            'alasan' => 'Keperluan yang jelas',
            ...$data,
        ], ['Accept' => 'application/json']);
    }

    /** @return array<string, Kehadiran> nama sesi => status */
    private function statusSesi(User $u, string $tanggal, ?string $jam = null): array
    {
        $sekarang = $jam === null ? null : CarbonImmutable::parse("{$tanggal} {$jam}");
        $hasil = [];
        foreach (app(StatusKehadiran::class)->rentang($u, CarbonImmutable::parse($tanggal), CarbonImmutable::parse($tanggal), $sekarang) as $c) {
            $hasil[$c->sesi->nama] = $c->status;
        }

        return $hasil;
    }

    public function test_g05_dinas_luar_setengah_hari_menutupi_datang_saja(): void
    {
        $guru = $this->pegawai(2);
        $izin = $this->ajukan($guru, ['jenis' => 'dinas_luar', 'tanggal_mulai' => '2026-12-07', 'jam_mulai' => '07:00', 'tanggal_selesai' => '2026-12-07', 'jam_selesai' => '11:00'])
            ->assertCreated()->json('data.id');

        $this->masukSebagai($this->pegawai(1))->patchJson("/api/v1/izin/{$izin}/setujui")->assertOk(); // kepala SD

        $status = $this->statusSesi($guru, '2026-12-07', '18:00');
        $this->assertSame(Kehadiran::DinasLuar, $status['Datang SD']);
        $this->assertSame(Kehadiran::Alpa, $status['Pulang SD']);
    }

    public function test_g06_cuti_tiga_hari_semua_sesi_cuti_dan_persentase_tidak_turun(): void
    {
        $guru = $this->pegawai(2);
        $id = $this->ajukan($guru, ['jenis' => 'cuti', 'jenis_cuti_id' => JenisCuti::query()->where('kode', 'tahunan')->value('id'),
            'tanggal_mulai' => '2026-12-08', 'tanggal_selesai' => '2026-12-10'])->assertCreated()->assertJsonPath('data.jumlah_hari', 3)->json('data.id');
        $this->masukSebagai($this->pegawai(1))->patchJson("/api/v1/izin/{$id}/setujui")->assertOk();

        $catatan = app(StatusKehadiran::class)->rentang($guru, CarbonImmutable::parse('2026-12-08'), CarbonImmutable::parse('2026-12-10'), CarbonImmutable::parse('2026-12-11 08:00'));
        $this->assertCount(6, $catatan);
        $this->assertSame([Kehadiran::Cuti], array_values(array_unique(array_map(fn ($c) => $c->status, $catatan), SORT_REGULAR)));
        $this->assertNull(StatusKehadiran::ringkas($catatan)['persen']); // semua hari dimaafkan, tidak dihitung 0%
        $this->assertSame(0, StatusKehadiran::ringkas($catatan)['alpa']);
    }

    public function test_g07_izin_ditolak_atau_dibatalkan_tetap_alpa(): void
    {
        $guru = $this->pegawai(2);
        $a = $this->ajukan($guru, ['jenis' => 'izin', 'tanggal_mulai' => '2026-12-07', 'tanggal_selesai' => '2026-12-07'])->json('data.id');
        $this->assertSame(Kehadiran::Belum, $this->statusSesi($guru, '2026-12-07', '07:00')['Datang SD']);

        $this->masukSebagai($this->pegawai(1))->patchJson("/api/v1/izin/{$a}/tolak", ['catatan' => ''])->assertUnprocessable();
        $this->masukSebagai($this->pegawai(1))->patchJson("/api/v1/izin/{$a}/tolak", ['catatan' => 'Tidak ada keterangan'])->assertOk();
        $this->assertSame(Kehadiran::Alpa, $this->statusSesi($guru, '2026-12-07', '18:00')['Datang SD']);

        $b = $this->ajukan($this->pegawai(3), ['jenis' => 'sakit', 'tanggal_mulai' => '2026-12-07', 'tanggal_selesai' => '2026-12-07'])->json('data.id');
        $this->masukSebagai($this->pegawai(3))->patchJson("/api/v1/izin/{$b}/batalkan")->assertOk();
        $this->assertSame(Kehadiran::Alpa, $this->statusSesi($this->pegawai(3), '2026-12-07', '18:00')['Datang SD']);
        $this->masukSebagai($this->pegawai(1))->patchJson("/api/v1/izin/{$b}/setujui")->assertStatus(409);
    }

    public function test_izin_susulan_paling_lambat_h_plus_2_dan_bukti_wajib(): void
    {
        $guru = $this->pegawai(2);
        $this->ajukan($guru, ['jenis' => 'sakit', 'tanggal_mulai' => '2026-12-04', 'tanggal_selesai' => '2026-12-04'])
            ->assertUnprocessable()->assertJsonPath('message', fn (string $m) => str_contains($m, 'H+2'));
        $this->ajukan($guru, ['jenis' => 'sakit', 'tanggal_mulai' => '2026-12-05', 'tanggal_selesai' => '2026-12-05'])->assertCreated();

        $this->masukSebagai($guru)->postJson('/api/v1/izin', ['jenis' => 'sakit', 'tanggal_mulai' => '2026-12-09', 'tanggal_selesai' => '2026-12-09', 'alasan' => 'Demam tinggi'])
            ->assertUnprocessable()->assertJsonPath('message', fn (string $m) => str_contains($m, 'Bukti wajib'));
    }

    public function test_pengajuan_tumpang_tindih_ditolak_dan_hanya_bisa_diubah_selama_diajukan(): void
    {
        $guru = $this->pegawai(2);
        $id = $this->ajukan($guru, ['jenis' => 'izin', 'tanggal_mulai' => '2026-12-08', 'tanggal_selesai' => '2026-12-09'])->json('data.id');
        $this->ajukan($guru, ['jenis' => 'sakit', 'tanggal_mulai' => '2026-12-09', 'tanggal_selesai' => '2026-12-09'])
            ->assertUnprocessable()->assertJsonPath('message', fn (string $m) => str_contains($m, 'beririsan'));

        $this->masukSebagai($guru)->post("/api/v1/izin/{$id}", ['jenis' => 'izin', 'tanggal_mulai' => '2026-12-08', 'tanggal_selesai' => '2026-12-08', 'alasan' => 'Cukup sehari saja'], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('data.tanggal_selesai', '2026-12-08');

        $this->masukSebagai($this->pegawai(1))->patchJson("/api/v1/izin/{$id}/setujui")->assertOk();
        $this->masukSebagai($guru)->post("/api/v1/izin/{$id}", ['jenis' => 'izin', 'tanggal_mulai' => '2026-12-08', 'tanggal_selesai' => '2026-12-08', 'alasan' => 'Ubah lagi'], ['Accept' => 'application/json'])
            ->assertStatus(409);
    }

    public function test_dinas_luar_massal_oleh_penyetuju_hanya_untuk_unitnya(): void
    {
        $smp = Unit::query()->where('kode', 'SMP')->value('id');
        $penyetuju = $this->pegawai(8);
        PenyetujuUnit::query()->create(['unit_id' => $smp, 'user_id' => $penyetuju->id]);

        $data = ['tanggal_mulai' => '2026-12-08', 'tanggal_selesai' => '2026-12-08', 'jam_mulai' => '07:00', 'jam_selesai' => '12:00', 'alasan' => 'Lomba guru berprestasi (ST/012)'];

        $this->masukSebagai($penyetuju)->postJson('/api/v1/izin/dinas', [...$data, 'user_ids' => [$this->pegawai(7)->id, $this->pegawai(2)->id]])
            ->assertForbidden()->assertJsonPath('message', fn (string $m) => str_contains($m, 'Nur Aini'));

        $this->masukSebagai($penyetuju)->postJson('/api/v1/izin/dinas', [...$data, 'user_ids' => [$this->pegawai(7)->id]])
            ->assertUnprocessable()->assertJsonPath('message', fn (string $m) => str_contains($m, 'surat tugas'));
        $this->masukSebagai($penyetuju)->post('/api/v1/izin/dinas', [
            ...$data, 'user_ids' => [$this->pegawai(7)->id, $this->pegawai(9)->id, $penyetuju->id],
            'bukti' => UploadedFile::fake()->create('surat-tugas.pdf', 80, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->assertSame(2, IzinPegawai::query()->where('status', StatusPengajuan::Disetujui->value)->where('jenis', JenisIzin::DinasLuar->value)->count());
        // Dinas penyetuju sendiri tetap menunggu penyetuju lain.
        $this->assertSame(StatusPengajuan::Diajukan, IzinPegawai::query()->where('user_id', $penyetuju->id)->firstOrFail()->status);
        $this->assertSame(1, IzinPegawai::query()->whereNotNull('kelompok')->distinct()->count('kelompok'));
    }

    public function test_bukti_hanya_untuk_pemilik_dan_penyetujunya(): void
    {
        $id = $this->ajukan($this->pegawai(2), ['jenis' => 'sakit', 'tanggal_mulai' => '2026-12-07', 'tanggal_selesai' => '2026-12-07'])->json('data.id');

        $this->masukSebagai($this->pegawai(2))->get("/api/v1/izin/{$id}/bukti")->assertOk();
        $this->masukSebagai($this->pegawai(1))->get("/api/v1/izin/{$id}/bukti")->assertOk();
        $this->masukSebagai($this->pegawai(7))->getJson("/api/v1/izin/{$id}/bukti")->assertForbidden();
    }
}
