<?php

namespace Tests\Feature;

use App\Enums\Kehadiran;
use App\Models\KoreksiKehadiran;
use App\Models\PengajuanKoreksi;
use App\Models\PenyetujuUnit;
use App\Models\Presensi;
use App\Models\Unit;
use App\Services\Presensi\StatusKehadiran;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\DataPresensi;
use Tests\TestCase;

/** Pengajuan koreksi & koreksi langsung (PLAN 5.7): G08. */
class KoreksiTest extends TestCase
{
    use DataPresensi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanPresensi('2026-12-07 06:30:00');
    }

    public function test_g08_lupa_pulang_diajukan_koreksi_disetujui_jadi_hadir_manual_tanpa_menambah_presensi(): void
    {
        $guru = $this->pegawai(2);
        $this->masukSebagai($guru)->postJson('/api/v1/presensi', ['sesi_presensi_id' => $this->sesi('Datang SD')->id, ...$this->titikDi('GDG-SD-A')])->assertCreated();

        $this->travelTo(CarbonImmutable::parse('2026-12-08 07:00:00'));
        $pulang = $this->sesi('Pulang SD');
        $this->masukSebagai($guru)->postJson('/api/v1/koreksi', ['sesi_presensi_id' => $pulang->id, 'tanggal' => '2026-12-07', 'jam_klaim' => '14:10', 'alasan' => 'Lupa presensi pulang'])
            ->assertCreated();
        // Pengajuan ganda ditolak; sesi yang tidak alpa tidak perlu dikoreksi.
        $this->masukSebagai($guru)->postJson('/api/v1/koreksi', ['sesi_presensi_id' => $pulang->id, 'tanggal' => '2026-12-07', 'alasan' => 'Lupa presensi pulang'])->assertStatus(409);
        $this->masukSebagai($guru)->postJson('/api/v1/koreksi', ['sesi_presensi_id' => $this->sesi('Datang SD')->id, 'tanggal' => '2026-12-07', 'alasan' => 'Sudah hadir'])->assertUnprocessable();

        $pengajuan = PengajuanKoreksi::query()->firstOrFail();
        $this->masukSebagai($guru)->patchJson("/api/v1/koreksi/{$pengajuan->id}/setujui")->assertForbidden();
        $this->masukSebagai($this->pegawai(1))->patchJson("/api/v1/koreksi/{$pengajuan->id}/setujui")->assertOk();

        $catatan = collect(app(StatusKehadiran::class)->rentang($guru, CarbonImmutable::parse('2026-12-07'), CarbonImmutable::parse('2026-12-07')))
            ->firstWhere(fn ($c) => $c->sesi->id === $pulang->id);
        $this->assertSame(Kehadiran::Hadir, $catatan->status);
        $this->assertSame('manual', $catatan->sumber());
        $this->assertSame('14.10', $catatan->jam());
        $this->assertSame(1, Presensi::query()->count());
    }

    public function test_pengajuan_koreksi_lewat_h_plus_2_ditolak(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-11 08:00:00'));

        $this->masukSebagai($this->pegawai(2))->postJson('/api/v1/koreksi', ['sesi_presensi_id' => $this->sesi('Pulang SD')->id, 'tanggal' => '2026-12-07', 'alasan' => 'Lupa presensi'])
            ->assertUnprocessable()->assertJsonPath('message', fn (string $m) => str_contains($m, 'H+2'));
    }

    public function test_koreksi_langsung_penyetuju_unitnya_sampai_h_plus_2_admin_tanpa_batas(): void
    {
        PenyetujuUnit::query()->create(['unit_id' => Unit::query()->where('kode', 'SMP')->value('id'), 'user_id' => $this->pegawai(8)->id]);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00'));
        $data = fn (int $pegawai, string $tanggal) => [
            'user_id' => $this->pegawai($pegawai)->id, 'sesi_presensi_id' => $this->sesi('Datang SMP')->id,
            'tanggal' => $tanggal, 'status' => 'hadir', 'jam' => '06:40', 'alasan' => 'HP mati, hadir di daftar manual',
        ];

        $this->masukSebagai($this->pegawai(8))->putJson('/api/v1/pantau/koreksi', $data(7, '2026-12-08'))->assertOk();
        $this->masukSebagai($this->pegawai(8))->putJson('/api/v1/pantau/koreksi', $data(7, '2026-12-07'))->assertForbidden();
        $this->masukSebagai($this->pegawai(8))->putJson('/api/v1/pantau/koreksi', $data(8, '2026-12-09'))->assertForbidden(); // diri sendiri
        $this->masukSebagai($this->pegawai(8))->putJson('/api/v1/pantau/koreksi', ['sesi_presensi_id' => $this->sesi('Datang SD')->id] + $data(2, '2026-12-09'))->assertForbidden();
        $this->masukSebagai($this->pegawai(7))->putJson('/api/v1/pantau/koreksi', $data(9, '2026-12-09'))->assertForbidden(); // pegawai biasa

        $this->masukSebagai($this->admin())->putJson('/api/v1/pantau/koreksi', $data(7, '2026-12-01'))->assertOk();
        $this->assertSame(2, KoreksiKehadiran::query()->count());
    }
}
