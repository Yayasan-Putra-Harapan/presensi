<?php

namespace Tests\Feature;

use App\Models\IzinPegawai;
use App\Models\PenyetujuUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\Persetujuan\PenentuPenyetuju;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\DataPresensi;
use Tests\TestCase;

/** CakupanPetugas & PenentuPenyetuju (PLAN 3.2, 5.5): G09, G21–G23. */
class HakAksesTest extends TestCase
{
    use DataPresensi, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->siapkanPresensi('2026-12-07 06:00:00');
    }

    private function izin(User $u): IzinPegawai
    {
        return IzinPegawai::query()->create([
            'user_id' => $u->id, 'jenis' => 'izin', 'mulai' => '2026-12-08 00:00', 'selesai' => '2026-12-09 00:00',
            'alasan' => 'Keperluan keluarga', 'status' => 'diajukan',
        ]);
    }

    private function unit(string $kode): int
    {
        return (int) Unit::query()->where('kode', $kode)->value('id');
    }

    public function test_g09_kepala_sd_tidak_bisa_melihat_atau_menyetujui_pegawai_smp_maupun_dirinya(): void
    {
        $kepalaSd = $this->pegawai(1);

        $this->masukSebagai($kepalaSd)->getJson('/api/v1/pantau')->assertOk()
            ->assertJsonPath('data.opsi_unit', [['value' => (string) $this->unit('SD'), 'label' => 'SD']])
            ->assertJson(fn ($j) => $j->where('data.baris', fn ($baris) => collect($baris)->every(fn ($b) => $b['unit'] === 'SD'))->etc());
        // Filter unit di luar cakupan diabaikan.
        $this->masukSebagai($kepalaSd)->getJson('/api/v1/pantau?unit='.$this->unit('SMP'))->assertOk()->assertJsonPath('data.unit_id', null);

        $izinSmp = $this->izin($this->pegawai(7));
        $this->masukSebagai($kepalaSd)->patchJson("/api/v1/izin/{$izinSmp->id}/setujui")->assertForbidden();

        $izinSendiri = $this->izin($kepalaSd);
        $this->masukSebagai($kepalaSd)->patchJson("/api/v1/izin/{$izinSendiri->id}/setujui")->assertForbidden();

        $this->masukSebagai($this->pegawai(2))->getJson('/api/v1/pantau')->assertForbidden(); // pegawai biasa
    }

    public function test_g21_penyetuju_ditunjuk_menggeser_kepala_sekolah_unit_itu(): void
    {
        PenyetujuUnit::query()->create(['unit_id' => $this->unit('SMP'), 'user_id' => $this->pegawai(8)->id]);
        $izinSmp = $this->izin($this->pegawai(7));
        $izinSd = $this->izin($this->pegawai(2));

        $this->masukSebagai($this->pegawai(6))->patchJson("/api/v1/izin/{$izinSmp->id}/setujui")->assertForbidden(); // kepala SMP hanya melihat
        $this->masukSebagai($this->pegawai(6))->getJson('/api/v1/pantau')->assertOk();
        $this->masukSebagai($this->pegawai(8))->patchJson("/api/v1/izin/{$izinSmp->id}/setujui")->assertOk();

        // SD belum punya penyetuju → kepala sekolah SD (peran Master Data).
        $this->masukSebagai($this->pegawai(1))->getJson('/api/v1/persetujuan')->assertOk()->assertJsonCount(1, 'data.izin')
            ->assertJsonPath('data.izin.0.tingkat', PenentuPenyetuju::TINGKAT_KEPALA_SEKOLAH);
        $this->masukSebagai($this->pegawai(1))->patchJson("/api/v1/izin/{$izinSd->id}/setujui")->assertOk();
    }

    public function test_g22_penyetuju_satu_satunya_mengajukan_naik_ke_kepala_lalu_cadangan(): void
    {
        $penyetuju = $this->pegawai(8);
        PenyetujuUnit::query()->create(['unit_id' => $this->unit('SMP'), 'user_id' => $penyetuju->id]);
        $sdm = $this->jadikanSdm($this->pegawai(14));
        $tanggal = CarbonImmutable::parse('2026-12-08');

        $this->izin($penyetuju);
        $this->masukSebagai($penyetuju)->getJson('/api/v1/persetujuan')->assertOk()->assertJsonCount(0, 'data.izin');

        $p = app(PenentuPenyetuju::class)->penyetujuUntuk($penyetuju, $tanggal);
        $this->assertSame(PenentuPenyetuju::TINGKAT_KEPALA_SEKOLAH, $p['tingkat']);
        $this->assertSame([$this->pegawai(6)->id], $p['penyetuju']->pluck('id')->all());

        // Kepala SMP mengajukan: penyetuju unit (Fadli) yang memproses. Bila Fadli juga dicabut → cadangan.
        $this->assertSame([$penyetuju->id], app(PenentuPenyetuju::class)->penyetujuUntuk($this->pegawai(6), $tanggal)['penyetuju']->pluck('id')->all());
        PenyetujuUnit::query()->delete();
        $cadangan = app(PenentuPenyetuju::class)->penyetujuUntuk($this->pegawai(6), $tanggal);
        $this->assertSame(PenentuPenyetuju::TINGKAT_CADANGAN, $cadangan['tingkat']);
        $this->assertEqualsCanonicalizing([$sdm->id, $this->pegawai(23)->id], $cadangan['penyetuju']->pluck('id')->all());
    }

    public function test_g23_penyetuju_diganti_pengajuan_pindah_dan_yang_lama_403(): void
    {
        $admin = $this->admin();
        $smp = $this->unit('SMP');
        $this->actingAs($admin)->post('/pengaturan/penyetuju', ['unit_id' => $smp, 'user_id' => $this->pegawai(8)->id])->assertSessionHasNoErrors();
        $izin = $this->izin($this->pegawai(7));
        $this->masukSebagai($this->pegawai(8))->getJson('/api/v1/persetujuan')->assertJsonCount(1, 'data.izin');

        $lama = PenyetujuUnit::query()->firstOrFail();
        $this->actingAs($admin)->delete("/pengaturan/penyetuju/{$lama->id}")->assertRedirect();
        $this->actingAs($admin)->post('/pengaturan/penyetuju', ['unit_id' => $smp, 'user_id' => $this->pegawai(9)->id])->assertSessionHasNoErrors();

        $this->masukSebagai($this->pegawai(8))->getJson('/api/v1/persetujuan')->assertForbidden();
        $this->masukSebagai($this->pegawai(8))->patchJson("/api/v1/izin/{$izin->id}/setujui")->assertForbidden();
        $this->masukSebagai($this->pegawai(9))->getJson('/api/v1/persetujuan')->assertJsonCount(1, 'data.izin');
        $this->masukSebagai($this->pegawai(9))->patchJson("/api/v1/izin/{$izin->id}/setujui")->assertOk();
    }

    public function test_sdm_dan_admin_selalu_bisa_memproses_dan_melihat_semua_unit(): void
    {
        $sdm = $this->jadikanSdm($this->pegawai(14));
        $izin = $this->izin($this->pegawai(7));

        $this->masukSebagai($sdm)->getJson('/api/v1/pantau')->assertOk()->assertJsonCount(6, 'data.opsi_unit');
        $this->masukSebagai($sdm)->patchJson("/api/v1/izin/{$izin->id}/setujui")->assertOk();
        $this->masukSebagai($this->admin())->getJson('/api/v1/rekap')->assertOk();
    }

    public function test_menu_pengaturan_sesuai_peran(): void
    {
        $this->withoutVite();
        $this->actingAs($this->pegawai(2))->get('/pengaturan/jam-kerja')->assertForbidden();
        $this->actingAs($this->pegawai(1))->get('/pengaturan/jam-kerja')->assertOk();          // kepala unit: lihat
        $this->actingAs($this->pegawai(1))->postJson('/pengaturan/hari-libur', [])->assertForbidden(); // tapi tidak mengubah
        $this->actingAs($this->pegawai(23))->get('/pengaturan/penyetuju')->assertOk();          // pimpinan: lihat
        $this->actingAs($this->pegawai(1))->get('/pengaturan/penyetuju')->assertForbidden();
        $this->actingAs($this->jadikanSdm($this->pegawai(14)))->get('/master/pengguna')->assertOk();
        $this->actingAs($this->pegawai(14))->putJson('/master/pengguna/'.$this->pegawai(2)->id, ['role' => 'sdm', 'wajib_presensi' => true])->assertForbidden();
    }
}
