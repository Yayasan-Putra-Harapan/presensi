<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jam kerja per unit (PLAN 5.1) dan hari libur per unit.
 *
 * Satu sesi = satu jendela presensi datang ATAU pulang untuk kategori & unit tertentu pada hari tertentu.
 * Mengubah jam kerja = isi berlaku_sampai di sesi lama lalu buat sesi baru, supaya rekap lama tetap
 * dihitung dengan jam lama.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sesi_presensi', function (Blueprint $table) {
            $table->id();
            $table->string('nama', 100)->comment('Mis. Datang SD, Pulang SD (Sabtu)');
            $table->string('jenis', 10)->comment('datang / pulang');
            $table->json('kategori')->comment('["guru"], ["karyawan"], atau keduanya');
            $table->json('hari')->comment('Hari berlaku ISO-8601: 1 = Senin ... 7 = Minggu');
            $table->time('jam_mulai')->comment('Jendela dibuka');
            $table->time('jam_selesai')->comment('Jendela ditutup; tidak melewati tengah malam');
            $table->time('batas_tepat_waktu')->nullable()->comment('Lewat jam ini = terlambat. NULL = status hadir');
            $table->date('berlaku_mulai')->nullable()->comment('NULL = sejak awal');
            $table->date('berlaku_sampai')->nullable()->comment('NULL = sampai sekarang');
            $table->boolean('is_active')->default(true);
            $table->text('keterangan')->nullable();
            $table->timestamps();

            $table->index(['is_active', 'jenis', 'jam_mulai']);
        });

        Schema::create('sesi_presensi_unit', function (Blueprint $table) {
            $table->foreignId('sesi_presensi_id')->constrained('sesi_presensi')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('unit')->restrictOnDelete();

            $table->primary(['sesi_presensi_id', 'unit_id']);
            $table->index('unit_id');
        });

        // Lokasi sah: presensi diterima bila titik GPS di dalam poligon salah satu gedung ini.
        Schema::create('gedung_sesi_presensi', function (Blueprint $table) {
            $table->foreignId('sesi_presensi_id')->constrained('sesi_presensi')->cascadeOnDelete();
            $table->foreignId('gedung_id')->constrained('gedung')->restrictOnDelete();

            $table->primary(['sesi_presensi_id', 'gedung_id']);
            $table->index('gedung_id');
        });

        Schema::create('hari_libur', function (Blueprint $table) {
            $table->id();
            $table->date('mulai');
            $table->date('selesai')->comment('Sama dengan mulai untuk libur satu hari');
            $table->string('keterangan');
            $table->timestamps();

            $table->index(['mulai', 'selesai']);
        });

        // Unit yang libur. Tanpa baris = libur semua unit.
        Schema::create('hari_libur_unit', function (Blueprint $table) {
            $table->foreignId('hari_libur_id')->constrained('hari_libur')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('unit')->restrictOnDelete();

            $table->primary(['hari_libur_id', 'unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hari_libur_unit');
        Schema::dropIfExists('hari_libur');
        Schema::dropIfExists('gedung_sesi_presensi');
        Schema::dropIfExists('sesi_presensi_unit');
        Schema::dropIfExists('sesi_presensi');
    }
};
