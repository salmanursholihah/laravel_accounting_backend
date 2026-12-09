<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** B17: Anggaran, Transfer Anggaran, Transaksi Favorit, Kategori Aset Tetap Pajak, Email Faktur Pajak. Aman dijalankan ulang. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('budgets')) {
            Schema::create('budgets', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->string('nama', 150);
                $t->unsignedSmallInteger('tahun');
                $t->unsignedBigInteger('account_id');
                $t->unsignedTinyInteger('periode'); // bulan kalender 1-12
                $t->decimal('nominal', 19, 4)->default(0);
                $t->boolean('is_aktif')->default(true);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'nama', 'tahun', 'account_id', 'periode'], 'uq_budgets_line');
                $t->index(['company_id', 'tahun', 'account_id'], 'idx_budgets_year_account');
            });
        }
        if (! Schema::hasTable('budget_transfers')) {
            Schema::create('budget_transfers', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->date('tanggal');
                $t->unsignedBigInteger('budget_asal_id');
                $t->unsignedBigInteger('budget_tujuan_id');
                $t->decimal('nominal', 19, 4);
                $t->string('keterangan', 500)->nullable();
                $t->string('status', 20)->default('aktif'); // aktif | batal
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('favorite_transactions')) {
            Schema::create('favorite_transactions', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->string('nama', 150);
                $t->string('jenis_dokumen', 40);
                $t->boolean('is_aktif')->default(true);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'nama'], 'uq_favorite_transactions_nama');
            });
        }
        if (! Schema::hasTable('tax_asset_categories')) {
            Schema::create('tax_asset_categories', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->string('kelompok', 100);
                $t->unsignedSmallInteger('umur_tahun');
                $t->decimal('tarif_garis_lurus', 9, 4);
                $t->decimal('tarif_saldo_menurun', 9, 4)->nullable();
                $t->boolean('is_aktif')->default(true);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'kelompok'], 'uq_tax_asset_categories_kelompok');
            });
        }
        if (! Schema::hasTable('tax_invoice_emails')) {
            Schema::create('tax_invoice_emails', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->unsignedBigInteger('sales_invoice_id')->index();
                $t->string('email_tujuan', 190);
                $t->date('tanggal');
                $t->string('pesan', 1000)->nullable();
                $t->string('status', 20)->default('terkirim'); // terkirim | gagal
                $t->string('galat', 500)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach (['tax_invoice_emails', 'tax_asset_categories', 'favorite_transactions', 'budget_transfers', 'budgets'] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
};
