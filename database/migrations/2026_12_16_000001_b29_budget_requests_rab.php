<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B29: Pengajuan Anggaran (RAB) dengan persetujuan bertahap (Akuntan lalu Owner/final).
 * RAB yang disetujui final menulis baris ke tabel `budgets` (lihat BudgetRequestService::apply). Aman dijalankan ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('budget_requests')) {
            Schema::create('budget_requests', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->string('nomor', 40)->nullable();                 // diberikan saat diajukan pertama kali (ALG-01: tanpa celah)
                $t->string('judul', 150);                            // dipakai sebagai `budgets.nama` saat diterapkan
                $t->unsignedSmallInteger('tahun');
                $t->string('keterangan', 1000)->nullable();
                $t->string('status', 20)->default('draft');          // draft | menunggu | disetujui | ditolak
                $t->decimal('total', 19, 4)->default(0);
                $t->unsignedSmallInteger('ronde')->default(0);       // naik setiap kali diajukan (ulang)
                $t->unsignedTinyInteger('langkah_aktif')->nullable(); // urutan tahap yang sedang menunggu
                $t->unsignedBigInteger('diajukan_oleh')->nullable();
                $t->timestamp('diajukan_pada')->nullable();
                $t->timestamp('diputuskan_pada')->nullable();
                $t->timestamp('diterapkan_pada')->nullable();
                $t->string('alasan_tolak', 500)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'nomor'], 'uq_budget_requests_nomor');
                $t->index(['company_id', 'status'], 'idx_budget_requests_status');
            });
        }

        if (! Schema::hasTable('budget_request_lines')) {
            Schema::create('budget_request_lines', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->unsignedBigInteger('budget_request_id');
                $t->unsignedBigInteger('account_id');
                $t->unsignedTinyInteger('periode');                  // bulan 1-12, sama dengan budgets.periode
                $t->decimal('nominal', 19, 4);
                $t->decimal('nominal_sebelumnya', 19, 4)->nullable(); // diisi saat diterapkan: nilai lama di `budgets` (null = baris baru)
                $t->string('catatan', 255)->nullable();
                $t->unique(['budget_request_id', 'account_id', 'periode'], 'uq_brl_line');
                $t->foreign('budget_request_id', 'fk_brl_request')->references('id')->on('budget_requests')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('budget_request_approvals')) {
            Schema::create('budget_request_approvals', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->unsignedBigInteger('budget_request_id');
                $t->unsignedSmallInteger('ronde');
                $t->unsignedTinyInteger('urutan');                   // 1 = Akuntan, 2 = Owner (final); lihat config/rab.php
                $t->string('kode', 20);
                $t->string('label', 60);
                $t->string('role_nama', 60);
                $t->string('status', 15)->default('menunggu');       // menunggu | disetujui | ditolak | dilewati | batal
                $t->string('catatan', 500)->nullable();
                $t->unsignedBigInteger('keputusan_oleh')->nullable();
                $t->timestamp('keputusan_pada')->nullable();
                $t->timestamps();
                $t->unique(['budget_request_id', 'ronde', 'urutan'], 'uq_bra_step');
                $t->foreign('budget_request_id', 'fk_bra_request')->references('id')->on('budget_requests')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['budget_request_approvals', 'budget_request_lines', 'budget_requests'] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
};
