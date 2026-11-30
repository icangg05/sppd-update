<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pelaksana & pengikut dari luar unit kerja/OPD (permintaan user 2026-11-27). OPD pembuat bisa memilih
 * pegawai OPD lain; SPPD-nya memakai anggaran, kop surat, dan alur persetujuan OPD pembuat, dan hanya
 * tampil di OPD pembuat. Ini menggantikan kebutuhan akun kedua Kadis/Sekretaris di unit Setda.
 *
 *  - sppd_requests.department_id: unit kerja pemilik SPPD. Sebelumnya tidak ada; seluruh aplikasi memakai
 *    unit pelaksana. Diisi dari unit pelaksana untuk SPPD lama, jadi tampilan data lama tidak berubah.
 *    SPPD baru: unit pelaksana, atau unit kerja pembuat bila pelaksana dari luar lingkupnya.
 *  - cross_opd_assignments: pilihan untuk pegawai saat bertugas dengan anggaran unit lain (per pegawai
 *    per unit pemilik), agar data di OPD asalnya tidak tersentuh: atasan tahap alur yang dipilih
 *    (pengganti users.atasan_id) dan PPTK/KPA/Bendahara (pengganti users.pptk_id dst.).
 */
return new class extends Migration
{
  public function up(): void
  {
    Schema::table('sppd_requests', function (Blueprint $table) {
      $table->foreignId('department_id')->nullable()->after('creator_id')
        ->constrained('departments')->nullOnDelete()
        ->comment('Unit kerja pemilik SPPD (anggaran, kop surat, alur, daftar SPPD)');
    });

    // Correlated subquery: berlaku di MySQL maupun SQLite (tes).
    DB::statement('UPDATE sppd_requests SET department_id = (SELECT users.department_id FROM users WHERE users.id = sppd_requests.user_id) WHERE department_id IS NULL');

    Schema::create('cross_opd_assignments', function (Blueprint $table) {
      $table->id();
      $table->foreignId('user_id')->constrained('users')->cascadeOnDelete()->comment('Pegawai dari luar unit pemilik');
      $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete()->comment('Unit kerja pemilik SPPD');
      $table->foreignId('atasan_id')->nullable()->constrained('users')->nullOnDelete()->comment('Pejabat tahap alur yang dipilih');
      $table->foreignId('pptk_id')->nullable()->constrained('users')->nullOnDelete();
      $table->foreignId('kpa_id')->nullable()->constrained('users')->nullOnDelete();
      $table->string('kpa_label', 150)->nullable();
      $table->foreignId('bendahara_id')->nullable()->constrained('users')->nullOnDelete();
      $table->timestamps();

      $table->unique(['user_id', 'department_id']);
    });
  }

  public function down(): void
  {
    Schema::dropIfExists('cross_opd_assignments');

    Schema::table('sppd_requests', function (Blueprint $table) {
      $table->dropConstrainedForeignId('department_id');
    });
  }
};
