<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 7D-3b2: Perubahan Aset Tetap (renovasi, koreksi umur, perubahan residu) + penanda hitung ulang ke depan pada aset. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->unsignedSmallInteger('susut_rebase_bulan')->nullable()->comment('Bulan ke-n mulai penyusutan garis lurus dihitung ulang dari sisa nilai dan sisa umur; null = rumus awal');
        });

        Schema::create('asset_changes', function (Blueprint $table) {
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->id();
            $table->unsignedBigInteger('company_id');
            $table->string('nomor', 50)->nullable()->comment('Diberikan saat Posting (ALG-01)');
            $table->date('tanggal')->comment('Tanggal dokumen; perubahan berlaku mulai bulan berikutnya');
            $table->unsignedBigInteger('asset_id');
            $table->decimal('tambah_harga', 19, 4)->default(0)->comment('Renovasi/penambahan harga perolehan');
            $table->unsignedSmallInteger('umur_baru')->nullable()->comment('Umur manfaat total baru (bulan); null = tetap');
            $table->decimal('residu_baru', 19, 4)->nullable()->comment('Nilai residu baru; null = tetap');
            $table->unsignedBigInteger('akun_sumber_id')->nullable()->comment('Kas/Bank/Hutang lawan jurnal renovasi; wajib bila tambah_harga > 0');
            $table->string('alasan', 500);
            $table->string('memo', 500)->nullable();
            $table->enum('status', ['draft', 'pending_approval', 'posted', 'void'])->default('draft');

            // snapshot saat Posting (dipakai Void untuk memulihkan aset)
            $table->decimal('harga_sebelum', 19, 4)->nullable();
            $table->decimal('residu_sebelum', 19, 4)->nullable();
            $table->unsignedSmallInteger('umur_sebelum')->nullable();
            $table->unsignedSmallInteger('rebase_sebelum')->nullable();
            $table->decimal('harga_sesudah', 19, 4)->nullable();
            $table->decimal('residu_sesudah', 19, 4)->nullable();
            $table->unsignedSmallInteger('umur_sesudah')->nullable();
            $table->unsignedSmallInteger('rebase_sesudah')->nullable()->comment('Bulan ke-n pertama yang memakai dasar baru');
            $table->decimal('akumulasi_saat_ubah', 19, 4)->nullable();

            $table->unsignedBigInteger('journal_id')->nullable()->comment('Null bila tanpa renovasi');
            $table->unsignedInteger('version')->default(1);
            $table->unsignedBigInteger('diposting_oleh')->nullable();
            $table->dateTime('diposting_pada')->nullable();
            $table->unsignedBigInteger('void_oleh')->nullable();
            $table->dateTime('void_pada')->nullable();
            $table->string('alasan_void', 500)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->dateTime('created_at');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->dateTime('updated_at');

            $table->unique(['id', 'company_id'], 'uq_asset_changes_id');
            $table->unique(['company_id', 'nomor'], 'uq_asset_changes_nomor');
            $table->index(['company_id', 'asset_id', 'status'], 'idx_asset_changes_asset');
            $table->foreign(['company_id'], 'fk_asset_chg_co')->references(['id'])->on('companies')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['asset_id', 'company_id'], 'fk_asset_chg_asset')->references(['id', 'company_id'])->on('fixed_assets')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['akun_sumber_id', 'company_id'], 'fk_asset_chg_akun')->references(['id', 'company_id'])->on('accounts')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['journal_id', 'company_id'], 'fk_asset_chg_journal')->references(['id', 'company_id'])->on('journals')->restrictOnDelete()->restrictOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_changes');
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->dropColumn('susut_rebase_bulan');
        });
    }
};
