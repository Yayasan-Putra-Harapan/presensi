<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cermin bangunan Master Data, riwayat unit pegawai, dan riwayat sinkronisasi (PLAN 4.2, 6.2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gedung', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('master_bangunan_id')->unique()->comment('bangunan.id di Master Data');
            $table->string('kode', 30)->index()->comment('bangunan.kode_bangunan');
            $table->string('nama');
            $table->foreignId('unit_id')->nullable()->constrained('unit')->restrictOnDelete();
            $table->json('poligon')->nullable()
                ->comment('Dari bangunan.area (GeoJSON) Master Data, dikonversi ke [[lat, lng], ...]. NULL = area belum digambar');
            $table->boolean('is_active')->default(true)->comment('false = dihapus di Master Data');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        /*
         * Unit & kategori pegawai per tanggal. Master Data tidak menyimpan riwayat mutasi maupun tanggal
         * keluar (M3), jadi riwayat dibuka/ditutup oleh sinkronisasi dan tanggalnya bisa dibetulkan admin.
         * Rentang inklusif: berlaku mulai..selesai; selesai NULL = masih berlaku.
         */
        Schema::create('riwayat_unit_pegawai', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('unit')->restrictOnDelete();
            $table->string('kategori', 20)->comment('guru / karyawan pada rentang ini');
            $table->date('mulai');
            $table->date('selesai')->nullable()->comment('Hari terakhir berlaku (inklusif)');
            $table->string('sumber', 20)->comment('sinkron / login / admin');
            $table->string('keterangan')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'mulai']);
            $table->index(['unit_id', 'mulai']);
        });

        Schema::create('sinkronisasi_master', function (Blueprint $table) {
            $table->id();
            $table->string('status', 20)->default('berjalan')->comment('berjalan, sukses, gagal');
            $table->string('sumber', 10)->comment('http / fake');
            $table->string('pemicu', 20)->comment('manual (tombol), jadwal, perintah (artisan), seeder');
            $table->foreignId('dipicu_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->json('bagian')->comment('["unit", "gedung", "pegawai"]');
            $table->json('ringkasan')->nullable()->comment('Jumlah dibuat/diperbarui/dinonaktifkan/konflik per bagian');
            $table->text('pesan')->nullable();
            $table->dateTime('mulai_at');
            $table->dateTime('selesai_at')->nullable();
            $table->timestamps();

            $table->index('mulai_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sinkronisasi_master');
        Schema::dropIfExists('riwayat_unit_pegawai');
        Schema::dropIfExists('gedung');
    }
};
