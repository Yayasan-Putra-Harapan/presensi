<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Presensi GPS (bentuknya sama persis dengan SiBoard, supaya ml-service memakai satu kontrak) dan
 * koreksi manual. Status izin, sakit, cuti, dinas luar, dan alpa tidak disimpan di `presensi`
 * (dihitung StatusKehadiran), jadi tabel itu hanya berisi titik GPS nyata untuk deteksi anomali.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presensi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('sesi_presensi_id')->constrained('sesi_presensi')->restrictOnDelete();
            $table->foreignId('gedung_id')->nullable()->comment('Poligon tempat titik terdeteksi (atau terdekat bila dalam toleransi)')
                ->constrained('gedung')->restrictOnDelete();
            $table->date('tanggal')->comment('Tanggal lokal (APP_TIMEZONE)');
            $table->dateTime('waktu')->comment('Waktu SERVER saat diterima: dasar status & menit terlambat');
            $table->dateTime('waktu_perangkat')->nullable()->comment('GeolocationPosition.timestamp, untuk diagnosis');
            // DOUBLE, bukan DECIMAL: pembulatan menghapus variasi kecil yang justru menjadi fitur deteksi.
            $table->double('latitude');
            $table->double('longitude');
            $table->double('akurasi')->nullable()->comment('coords.accuracy, meter');
            $table->string('status', 20)->comment('tepat_waktu / terlambat / hadir (sesi tanpa batas)');
            $table->string('user_agent', 500)->nullable()->comment('Audit. IP tidak disimpan');
            $table->timestamps();

            $table->unique(['user_id', 'sesi_presensi_id', 'tanggal'], 'presensi_sekali_per_sesi');
            $table->index('waktu');
            $table->index(['tanggal', 'sesi_presensi_id']);
        });

        // Koreksi petugas (atau pengajuan koreksi pegawai yang disetujui). Mengalahkan presensi GPS & izin.
        Schema::create('koreksi_kehadiran', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('sesi_presensi_id')->constrained('sesi_presensi')->restrictOnDelete();
            $table->date('tanggal');
            $table->string('status', 20)->comment('hadir / dinas_luar / izin / sakit / cuti / alpa');
            $table->time('jam')->nullable()->comment('Jam sebenarnya (dari pengajuan koreksi), hanya informasi');
            $table->text('alasan');
            $table->foreignId('dicatat_oleh')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'sesi_presensi_id', 'tanggal'], 'koreksi_sekali_per_sesi');
            $table->index(['tanggal', 'sesi_presensi_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('koreksi_kehadiran');
        Schema::dropIfExists('presensi');
    }
};
