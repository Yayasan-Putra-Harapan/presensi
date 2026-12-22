<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hasil deteksi anomali presensi (sprint ML, PLAN SiBoard 4.6–4.10 & PLAN Presensi 10).
 *
 *   riwayat_deteksi       : log tiap batch (fake GPS lewat ml-service, titip absen rule-based)
 *   deteksi_anomali       : skor isolation forest per (pegawai, minggu) + tinjauan admin
 *   indikasi_titip_absen  : pasangan presensi berdekatan (jarak ≤ D m, selisih ≤ T detik) + tinjauan
 *
 * Tabel `presensi` tidak diubah: deteksi hanya membaca dan tidak pernah menolak presensi.
 * Tinjauan admin menjadi label data riil untuk pelatihan ulang (presensi:ekspor-dataset).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('riwayat_deteksi', function (Blueprint $table) {
            $table->id();
            $table->string('jenis', 20)->comment('fake_gps / titip_absen');
            $table->date('minggu_mulai')->comment('Senin minggu yang diproses');
            $table->string('status', 20)->comment('berjalan / sukses / gagal');
            $table->string('pemicu', 20)->comment('jadwal / perintah / manual');
            $table->foreignId('dipicu_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('jumlah_presensi')->default(0);
            $table->unsignedInteger('jumlah_diproses')->default(0)->comment('fake_gps: pengguna-minggu; titip_absen: pasangan');
            $table->unsignedInteger('jumlah_anomali')->default(0);
            $table->unsignedInteger('jumlah_data_kurang')->default(0);
            $table->string('model_versi', 60)->nullable();
            $table->text('pesan')->nullable();
            $table->dateTime('mulai_at');
            $table->dateTime('selesai_at')->nullable();
            $table->timestamps();

            $table->index(['minggu_mulai', 'jenis']);
        });

        Schema::create('deteksi_anomali', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('minggu_mulai');
            $table->unsignedSmallInteger('jumlah_presensi');
            // Variansi populasi (derajat²) apa adanya: angka kecil, DOUBLE supaya tidak terbulatkan.
            $table->double('var_lat');
            $table->double('var_lon');
            $table->double('f_lat')->comment('log10(1e10·var_lat + eps)');
            $table->double('f_lon');
            $table->double('simpangan_m')->nullable()->comment('Perkiraan simpangan baku posisi, meter');
            $table->double('skor')->nullable()->comment('s(x, n), null bila data_kurang');
            $table->double('ambang')->nullable();
            $table->double('eps')->nullable();
            $table->string('label', 20)->comment('normal / anomali / data_kurang');
            $table->string('model_versi', 60);
            $table->boolean('perlu_ditinjau')->default(false)->comment('Anomali + sampel acak normal (memperkirakan anomali yang lolos)');
            $table->string('tinjauan', 20)->nullable()->comment('terkonfirmasi / bukan_anomali');
            $table->text('catatan_tinjauan')->nullable();
            $table->foreignId('ditinjau_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('ditinjau_at')->nullable();
            $table->foreignId('riwayat_deteksi_id')->nullable()->constrained('riwayat_deteksi')->nullOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'minggu_mulai']);
            $table->index(['minggu_mulai', 'label']);
        });

        Schema::create('indikasi_titip_absen', function (Blueprint $table) {
            $table->id();
            $table->date('minggu_mulai');
            $table->date('tanggal');
            // a = presensi lebih dulu, b = sesudahnya.
            $table->foreignId('presensi_a_id')->constrained('presensi')->cascadeOnDelete();
            $table->foreignId('presensi_b_id')->constrained('presensi')->cascadeOnDelete();
            $table->foreignId('user_a_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('user_b_id')->constrained('users')->restrictOnDelete();
            $table->double('jarak_meter');
            $table->unsignedInteger('selisih_detik');
            $table->string('tinjauan', 20)->nullable()->comment('terkonfirmasi / bukan_anomali');
            $table->text('catatan_tinjauan')->nullable();
            $table->foreignId('ditinjau_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('ditinjau_at')->nullable();
            $table->foreignId('riwayat_deteksi_id')->nullable()->constrained('riwayat_deteksi')->nullOnDelete();
            $table->timestamps();

            $table->unique(['presensi_a_id', 'presensi_b_id']);
            $table->index(['minggu_mulai', 'tanggal']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('indikasi_titip_absen');
        Schema::dropIfExists('deteksi_anomali');
        Schema::dropIfExists('riwayat_deteksi');
    }
};
