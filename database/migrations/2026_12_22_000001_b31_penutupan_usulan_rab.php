<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B31 tahap 1: penutupan usulan RAB per tahun anggaran.
 *  - budget_deadlines         : satu baris per perusahaan dan tahun anggaran (tanggal buka dan tutup).
 *  - budget_deadline_openings : pembukaan kembali untuk satu divisi setelah deadline (alasan wajib, ada batas tanggal).
 * Hanya tambahan: tidak mengubah tabel lama. Perusahaan/tahun tanpa baris deadline = tidak ada pembatasan (perilaku lama).
 * Aman dijalankan ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('budget_deadlines')) {
            Schema::create('budget_deadlines', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->unsignedSmallInteger('tahun');
                $t->date('buka_pada')->nullable();
                $t->date('tutup_pada');
                $t->string('catatan', 255)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'tahun'], 'uq_budget_deadlines');
            });
        }

        if (! Schema::hasTable('budget_deadline_openings')) {
            Schema::create('budget_deadline_openings', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->unsignedBigInteger('division_id');
                $t->unsignedSmallInteger('tahun');
                $t->date('sampai');
                $t->string('alasan', 255);
                $t->unsignedBigInteger('dibuka_oleh')->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'division_id', 'tahun'], 'uq_budget_deadline_openings');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_deadline_openings');
        Schema::dropIfExists('budget_deadlines');
    }
};
