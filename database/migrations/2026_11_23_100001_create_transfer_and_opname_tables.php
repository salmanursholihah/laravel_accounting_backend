<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * B4: Pemindahan Barang (stock_transfers), Perintah Stok Opname (stock_opname_orders), Hasil Stok Opname
 * (stock_opname_results), masing-masing header + baris. Mengikuti pola stock_adjustments (migrasi 2026_11_18_100001).
 */
return new class extends Migration
{
    private function base(Blueprint $t): void
    {
        $t->charset = 'utf8mb4';
        $t->collation = 'utf8mb4_0900_ai_ci';
    }

    private function audit(Blueprint $t): void
    {
        $t->unsignedInteger('version')->default(1);
        $t->unsignedBigInteger('created_by')->nullable();
        $t->dateTime('created_at');
        $t->unsignedBigInteger('updated_by')->nullable();
        $t->dateTime('updated_at');
    }

    private function postCols(Blueprint $t): void
    {
        $t->unsignedBigInteger('diposting_oleh')->nullable();
        $t->dateTime('diposting_pada')->nullable();
        $t->unsignedBigInteger('void_oleh')->nullable();
        $t->dateTime('void_pada')->nullable();
        $t->string('alasan_void', 500)->nullable();
    }

    private function wh(Blueprint $t, string $table, string $col, string $short): void
    {
        $t->foreign([$col, 'company_id'], "fk_{$table}_{$short}")->references(['id', 'company_id'])->on('warehouses')->restrictOnDelete()->restrictOnUpdate();
    }

    public function up(): void
    {
        // ------------------------------------------------------------------ Pemindahan Barang
        Schema::create('stock_transfers', function (Blueprint $t) {
            $this->base($t);
            $t->id();
            $t->char('public_id', 26);
            $t->unsignedBigInteger('company_id');
            $t->string('nomor', 50)->nullable()->comment('Diisi saat Posting (ALG-01)');
            $t->date('tanggal');
            $t->enum('status', ['draft', 'pending_approval', 'posted', 'void'])->default('draft');
            $t->unsignedBigInteger('gudang_asal_id');
            $t->unsignedBigInteger('gudang_tujuan_id');
            $t->string('memo', 500)->nullable();
            $this->postCols($t);
            $t->string('source_type', 60)->nullable()->comment('Mis. item_request (Permintaan Barang, B8)');
            $t->unsignedBigInteger('source_id')->nullable();
            $this->audit($t);

            $t->unique(['public_id'], 'uq_stock_transfers_public');
            $t->unique(['company_id', 'nomor'], 'uq_stock_transfers_nomor');
            $t->unique(['id', 'company_id'], 'uq_stock_transfers_id');
            $t->index(['company_id', 'status', 'tanggal', 'id'], 'idx_stock_transfers_status');
            $t->foreign(['company_id'], 'fk_stock_transfers_co')->references(['id'])->on('companies')->restrictOnDelete()->restrictOnUpdate();
            $this->wh($t, 'stock_transfers', 'gudang_asal_id', 'asal');
            $this->wh($t, 'stock_transfers', 'gudang_tujuan_id', 'tuju');
        });
        DB::statement('ALTER TABLE `stock_transfers` ADD CONSTRAINT `chk_stf_gudang` CHECK (gudang_asal_id <> gudang_tujuan_id)');

        Schema::create('stock_transfers_lines', function (Blueprint $t) {
            $this->base($t);
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->unsignedBigInteger('stock_transfer_id');
            $t->unsignedSmallInteger('line_no');
            $t->unsignedBigInteger('item_id');
            $t->string('deskripsi', 500)->nullable();
            $t->decimal('qty', 18, 4)->comment('Satuan dasar');
            $t->decimal('harga_satuan', 19, 4)->default(0)->comment('HPP asal; diisi saat Posting');
            $t->decimal('nilai', 19, 4)->default(0)->comment('Diisi saat Posting dari hasil mutasi stok');

            $t->unique(['stock_transfer_id', 'line_no'], 'uq_stl_no');
            $t->unique(['stock_transfer_id', 'item_id'], 'uq_stl_item');
            $t->foreign(['company_id'], 'fk_stl_co')->references(['id'])->on('companies')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['stock_transfer_id', 'company_id'], 'fk_stl_hdr')->references(['id', 'company_id'])->on('stock_transfers')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['item_id', 'company_id'], 'fk_stl_item')->references(['id', 'company_id'])->on('items')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE `stock_transfers_lines` ADD CONSTRAINT `chk_stl_qty` CHECK (qty > 0)');

        // ------------------------------------------------------------------ Perintah Stok Opname
        Schema::create('stock_opname_orders', function (Blueprint $t) {
            $this->base($t);
            $t->id();
            $t->char('public_id', 26);
            $t->unsignedBigInteger('company_id');
            $t->string('nomor', 50)->nullable();
            $t->date('tanggal');
            $t->enum('status', ['berjalan', 'selesai', 'batal'])->default('berjalan');
            $t->unsignedBigInteger('warehouse_id');
            $t->string('catatan', 500)->nullable();
            $this->audit($t);

            $t->unique(['public_id'], 'uq_sopo_public');
            $t->unique(['company_id', 'nomor'], 'uq_sopo_nomor');
            $t->unique(['id', 'company_id'], 'uq_sopo_id');
            $t->index(['company_id', 'status', 'tanggal', 'id'], 'idx_sopo_status');
            $t->foreign(['company_id'], 'fk_sopo_co')->references(['id'])->on('companies')->restrictOnDelete()->restrictOnUpdate();
            $this->wh($t, 'stock_opname_orders', 'warehouse_id', 'wh');
        });

        Schema::create('stock_opname_orders_lines', function (Blueprint $t) {
            $this->base($t);
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->unsignedBigInteger('order_id');
            $t->unsignedBigInteger('item_id');
            $t->decimal('qty_sistem', 18, 4)->comment('Snapshot saldo saat Perintah dibuat');

            $t->unique(['order_id', 'item_id'], 'uq_sopol_item');
            $t->foreign(['company_id'], 'fk_sopol_co')->references(['id'])->on('companies')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['order_id', 'company_id'], 'fk_sopol_hdr')->references(['id', 'company_id'])->on('stock_opname_orders')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['item_id', 'company_id'], 'fk_sopol_item')->references(['id', 'company_id'])->on('items')->restrictOnDelete()->restrictOnUpdate();
        });

        // ------------------------------------------------------------------ Hasil Stok Opname
        Schema::create('stock_opname_results', function (Blueprint $t) {
            $this->base($t);
            $t->id();
            $t->char('public_id', 26);
            $t->unsignedBigInteger('company_id');
            $t->string('nomor', 50)->nullable()->comment('Diisi saat Posting (ALG-01)');
            $t->date('tanggal');
            $t->enum('status', ['draft', 'pending_approval', 'posted', 'void'])->default('draft');
            $t->unsignedBigInteger('order_id');
            $t->unsignedBigInteger('warehouse_id');
            $t->string('memo', 500)->nullable();
            $t->unsignedBigInteger('journal_id')->nullable();
            $this->postCols($t);
            $this->audit($t);

            $t->unique(['public_id'], 'uq_sopr_public');
            $t->unique(['company_id', 'nomor'], 'uq_sopr_nomor');
            $t->unique(['id', 'company_id'], 'uq_sopr_id');
            $t->index(['company_id', 'status', 'tanggal', 'id'], 'idx_sopr_status');
            $t->index(['order_id'], 'idx_sopr_order');
            $t->foreign(['company_id'], 'fk_sopr_co')->references(['id'])->on('companies')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['order_id', 'company_id'], 'fk_sopr_order')->references(['id', 'company_id'])->on('stock_opname_orders')->restrictOnDelete()->restrictOnUpdate();
            $this->wh($t, 'stock_opname_results', 'warehouse_id', 'wh');
            $t->foreign(['journal_id', 'company_id'], 'fk_sopr_journal')->references(['id', 'company_id'])->on('journals')->restrictOnDelete()->restrictOnUpdate();
        });

        Schema::create('stock_opname_results_lines', function (Blueprint $t) {
            $this->base($t);
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->unsignedBigInteger('result_id');
            $t->unsignedSmallInteger('line_no');
            $t->unsignedBigInteger('item_id');
            $t->string('deskripsi', 500)->nullable();
            $t->decimal('qty_sistem', 18, 4);
            $t->decimal('qty_fisik', 18, 4);
            $t->decimal('qty_selisih', 18, 4)->comment('fisik - sistem; + masuk, - keluar');
            $t->decimal('harga_satuan', 19, 4)->nullable()->comment('Opsional untuk selisih +; kosong = HPP rata-rata');
            $t->decimal('nilai', 19, 4)->default(0)->comment('Diisi saat Posting');

            $t->unique(['result_id', 'line_no'], 'uq_sorl_no');
            $t->unique(['result_id', 'item_id'], 'uq_sorl_item');
            $t->foreign(['company_id'], 'fk_sorl_co')->references(['id'])->on('companies')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['result_id', 'company_id'], 'fk_sorl_hdr')->references(['id', 'company_id'])->on('stock_opname_results')->restrictOnDelete()->restrictOnUpdate();
            $t->foreign(['item_id', 'company_id'], 'fk_sorl_item')->references(['id', 'company_id'])->on('items')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE `stock_opname_results_lines` ADD CONSTRAINT `chk_sorl_fisik` CHECK (qty_fisik >= 0)');
    }

    public function down(): void
    {
        foreach (['stock_opname_results_lines', 'stock_opname_results', 'stock_opname_orders_lines', 'stock_opname_orders', 'stock_transfers_lines', 'stock_transfers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
