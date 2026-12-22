<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MODUL SEMENTARA, lihat PLAN 5.5 & 7.5: penyetuju izin/cuti/koreksi per unit. Tidak dirujuk FK oleh
 * tabel presensi, dan hanya dibaca lewat App\Services\Persetujuan, supaya bisa dipindah ke aplikasi
 * lain (SDM/MDM) tanpa membongkar presensi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penyetuju_unit', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained('unit')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('keterangan')->nullable()->comment('Mis. Wakil kepala bidang kepegawaian');
            $table->timestamps();

            $table->unique(['unit_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penyetuju_unit');
    }
};
