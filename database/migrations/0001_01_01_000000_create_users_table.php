<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cermin unit & pegawai Master Data (PLAN 1.3, 6.2).
 *
 * `unit` dan `users` (pegawai) adalah salinan BACA-SAJA, dikunci dengan ID Master Data. Hanya kolom yang
 * dipakai untuk mencari, memfilter, mengurutkan, atau logika yang disalin; NIK, email, telepon, alamat,
 * tempat/tanggal lahir, dan foto diambil dari GET /karyawan/{id} saat dibutuhkan (tidak disimpan).
 *
 * Baris users dengan master_karyawan_id NULL adalah akun lokal (admin IT) dengan email & kata sandi
 * lokal. Akun Master Data tidak menyimpan email maupun kata sandi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('master_unit_id')->unique()->comment('units.id di Master Data');
            $table->string('kode', 20)->index()->comment('units.kode_unit, mis. SD, SMP, BOARDING');
            $table->string('nama', 100);
            $table->string('jenjang', 20)->nullable()->comment('TPA, PG, TK, SD, SMP, SMA, BOARDING');
            $table->boolean('is_active')->default(true)->comment('false = nonaktif / dihapus di Master Data');
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('master_karyawan_id')->nullable()->unique()
                ->comment('karyawan.id di Master Data (guru & karyawan satu tabel). NULL = akun lokal');
            $table->unsignedBigInteger('master_user_id')->nullable()->unique()
                ->comment('users.id di Master Data. Diisi saat pegawai login (sinkron tidak memakai GET /users)');
            $table->string('name');
            $table->string('nomor_induk', 30)->nullable()->index()->comment('NIP, bila kosong NUPTK');
            $table->foreignId('unit_id')->nullable()->comment('Unit sekarang; unit per tanggal ada di riwayat_unit_pegawai')
                ->constrained('unit')->restrictOnDelete();
            $table->json('peran_master')->nullable()->comment('karyawan.roles Master Data, mis. ["guru","kepala_sekolah"]');
            $table->string('kategori', 20)->nullable()->comment('guru / karyawan, turunan peran_master');
            $table->string('status_kepegawaian', 20)->nullable()->comment('tetap / kontrak / honorer (Master Data)');
            $table->date('tanggal_masuk')->nullable()->comment('Wajib presensi sejak tanggal ini');

            // Milik aplikasi ini (tidak disentuh sinkronisasi)
            $table->string('role', 20)->nullable()->comment('admin / sdm. NULL = pegawai biasa');
            $table->boolean('wajib_presensi')->default(true)->comment('false = dibebaskan (mis. ketua yayasan)');

            $table->boolean('is_active')->default(true);
            $table->string('status_master', 20)->nullable()->comment('aktif / nonaktif / dihapus. NULL = akun lokal');
            $table->timestamp('synced_at')->nullable()->comment('Terakhir disalin dari Master Data');

            // Hanya akun lokal
            $table->string('email')->nullable()->unique()->comment('Hanya akun lokal');
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password')->nullable()->comment('Hanya akun lokal; akun Master Data login lewat Master Data');
            $table->rememberToken();
            $table->timestamps();

            $table->index(['unit_id', 'is_active']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
        Schema::dropIfExists('unit');
    }
};
