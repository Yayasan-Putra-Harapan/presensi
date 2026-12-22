<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pengajuan koreksi oleh pegawai sendiri (lupa presensi / GPS gagal padahal hadir), PLAN 5.7. Disetujui
 * → baris koreksi_kehadiran berstatus hadir (manual); tabel presensi tidak bertambah.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengajuan_koreksi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('sesi_presensi_id')->constrained('sesi_presensi')->restrictOnDelete();
            $table->date('tanggal');
            $table->time('jam_klaim')->nullable()->comment('Jam sebenarnya datang/pulang menurut pegawai');
            $table->text('alasan');
            $table->string('bukti_path')->nullable();
            $table->string('status', 20)->default('diajukan')->comment('diajukan / disetujui / ditolak / dibatalkan');
            $table->foreignId('diproses_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('diproses_at')->nullable();
            $table->text('catatan_proses')->nullable();
            $table->foreignId('koreksi_kehadiran_id')->nullable()->constrained('koreksi_kehadiran')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'tanggal']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pengajuan_koreksi');
    }
};
