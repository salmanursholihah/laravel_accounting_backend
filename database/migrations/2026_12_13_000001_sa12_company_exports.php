<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SA-12: riwayat ekspor satu perusahaan ke berkas di server. Hanya metadata; isi data ada di berkas, bukan di tabel ini. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_company_exports', function (Blueprint $t) {
            $t->charset = 'utf8mb4';
            $t->collation = 'utf8mb4_0900_ai_ci';
            $t->id();
            $t->unsignedBigInteger('company_id')->comment('tanpa FK: perusahaan boleh hilang, riwayat tetap');
            $t->string('status', 10)->default('mengantre')->comment('mengantre|berjalan|selesai|gagal|dihapus');
            $t->string('nama_berkas', 120)->nullable();
            $t->unsignedBigInteger('ukuran_byte')->nullable();
            $t->char('checksum', 64)->nullable();
            $t->unsignedInteger('jumlah_tabel')->nullable();
            $t->unsignedBigInteger('jumlah_baris')->nullable();
            $t->string('galat', 160)->nullable()->comment('kelas galat atau pesan aturan; tanpa data tenant');
            $t->unsignedBigInteger('dibuat_oleh')->nullable();
            $t->dateTime('selesai')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'status'], 'ix_pce_company_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_company_exports');
    }
};
