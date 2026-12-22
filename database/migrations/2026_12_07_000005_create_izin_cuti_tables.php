<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Izin, sakit, cuti, dan dinas luar pegawai (PLAN 5.4), beserta jenis & penyesuaian kuota cuti.
 * `jenis_cuti` dan `penyesuaian_kuota_cuti` adalah MODUL SEMENTARA (PLAN 5.6 & 7.5): hanya dibaca lewat
 * App\Services\Cuti, dan satu-satunya FK dari tabel presensi adalah izin_pegawai.jenis_cuti_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('jenis_cuti', function (Blueprint $table) {
            $table->id();
            $table->string('kode', 30)->unique()->comment('Mis. tahunan, melahirkan. Dipakai ekspor lintas aplikasi');
            $table->string('nama', 100);
            $table->unsignedSmallInteger('jatah')->nullable()->comment('Hari. NULL = tanpa batas');
            $table->string('jatah_per', 20)->default('periode')->comment('periode = kuota per periode; pengajuan = maks per pengajuan');
            $table->string('satuan', 20)->default('hari_kerja')->comment('hari_kerja / hari_kalender');
            $table->unsignedSmallInteger('masa_kerja_min_bulan')->default(0)->comment('Berhak setelah n bulan sejak tanggal_masuk');
            $table->json('status_kepegawaian')->nullable()->comment('Yang berhak, mis. ["tetap","kontrak"]. NULL = semua');
            $table->boolean('wajib_bukti')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('urutan')->default(0);
            $table->text('keterangan')->nullable();
            $table->timestamps();
        });

        Schema::create('izin_pegawai', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('jenis', 20)->comment('sakit / izin / cuti / dinas_luar');
            $table->foreignId('jenis_cuti_id')->nullable()->comment('Wajib bila jenis = cuti')
                ->constrained('jenis_cuti')->restrictOnDelete();
            $table->dateTime('mulai');
            $table->dateTime('selesai')->comment('Eksklusif. Cuti: pukul 00.00 sehari setelah tanggal terakhir');
            $table->unsignedSmallInteger('jumlah_hari')->nullable()->comment('Cuti: hari yang dihitung (hari kerja/kalender), disimpan saat diajukan & disetujui');
            $table->json('rincian_hari')->nullable()->comment('Cuti: {"2026": 3, "2027": 1} hari per periode cuti, untuk kuota per periode');
            $table->text('alasan');
            $table->string('bukti_path')->nullable();
            $table->string('status', 20)->default('diajukan')->comment('diajukan / disetujui / ditolak / dibatalkan');
            $table->uuid('kelompok')->nullable()->comment('Dinas luar massal satu surat tugas');
            $table->foreignId('dibuat_oleh')->nullable()->comment('Petugas pembuat dinas luar massal; NULL = diajukan sendiri')
                ->constrained('users')->nullOnDelete();
            $table->foreignId('diproses_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('diproses_at')->nullable();
            $table->text('catatan_proses')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'mulai']);
            $table->index('status');
            $table->index(['jenis_cuti_id', 'status']);
            $table->index('kelompok');
        });

        Schema::create('penyesuaian_kuota_cuti', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('jenis_cuti_id')->constrained('jenis_cuti')->restrictOnDelete();
            $table->unsignedSmallInteger('periode')->comment('Tahun awal periode, mis. 2026 (atau 2026/2027 → 2026)');
            $table->smallInteger('jumlah')->comment('+/- hari');
            $table->string('alasan');
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'jenis_cuti_id', 'periode']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penyesuaian_kuota_cuti');
        Schema::dropIfExists('izin_pegawai');
        Schema::dropIfExists('jenis_cuti');
    }
};
