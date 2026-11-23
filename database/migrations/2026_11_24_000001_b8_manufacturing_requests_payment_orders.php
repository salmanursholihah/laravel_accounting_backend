<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** B8: Permintaan Barang, Perintah Pembayaran, Pekerjaan Pesanan (+ Penambahan Bahan, + Penyelesaian). Aman dijalankan ulang (hasTable). */
return new class extends Migration
{
    private function head(Blueprint $t): void
    {
        $t->id();
        $t->unsignedBigInteger('company_id')->index();
        $t->string('public_id', 40)->unique();
        $t->string('nomor', 60)->nullable();
        $t->string('status', 20)->default('draft');
        $t->unsignedInteger('version')->default(1);
        $t->unsignedBigInteger('created_by')->nullable();
        $t->unsignedBigInteger('updated_by')->nullable();
    }

    private function posted(Blueprint $t): void
    {
        $t->unsignedBigInteger('journal_id')->nullable();
        $t->unsignedBigInteger('diposting_oleh')->nullable();
        $t->dateTime('diposting_pada')->nullable();
        $t->unsignedBigInteger('void_oleh')->nullable();
        $t->dateTime('void_pada')->nullable();
        $t->string('alasan_void', 500)->nullable();
    }

    private function line(Blueprint $t, string $fk): void
    {
        $t->id();
        $t->unsignedBigInteger('company_id')->index();
        $t->unsignedBigInteger($fk)->index();
        $t->unsignedInteger('line_no');
    }

    public function up(): void
    {
        if (! Schema::hasTable('item_requests')) {
            Schema::create('item_requests', function (Blueprint $t) {
                $this->head($t);
                $t->date('tanggal');
                $t->date('kebutuhan_tanggal')->nullable();
                $t->unsignedBigInteger('pemohon_id')->nullable();
                $t->unsignedBigInteger('warehouse_id')->nullable();
                $t->string('keterangan', 500)->nullable();
                $t->dateTime('dibuka_pada')->nullable();
                $t->dateTime('ditutup_pada')->nullable();
                $t->string('alasan_batal', 500)->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'nomor']);
            });
            Schema::create('item_request_lines', function (Blueprint $t) {
                $this->line($t, 'item_request_id');
                $t->unsignedBigInteger('item_id');
                $t->string('deskripsi', 500)->nullable();
                $t->decimal('qty', 18, 4);
                $t->decimal('qty_dipenuhi', 18, 4)->default(0);
            });
        }

        if (! Schema::hasTable('payment_orders')) {
            Schema::create('payment_orders', function (Blueprint $t) {
                $this->head($t);
                $t->date('tanggal_rencana');
                $t->unsignedBigInteger('rekening_id')->nullable();
                $t->string('memo', 500)->nullable();
                $t->dateTime('dieksekusi_pada')->nullable();
                $t->string('alasan_batal', 500)->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'nomor']);
            });
            Schema::create('payment_order_lines', function (Blueprint $t) {
                $this->line($t, 'payment_order_id');
                $t->unsignedBigInteger('purchase_invoice_id');
                $t->unsignedBigInteger('contact_id');
                $t->decimal('nominal', 19, 4);
                $t->unsignedBigInteger('purchase_payment_id')->nullable();
            });
        }

        if (! Schema::hasTable('work_orders')) {
            Schema::create('work_orders', function (Blueprint $t) {
                $this->head($t);
                $t->date('tanggal');
                $t->unsignedBigInteger('item_hasil_id');
                $t->unsignedBigInteger('warehouse_hasil_id');
                $t->decimal('qty_rencana', 18, 4);
                $t->string('memo', 500)->nullable();
                $t->boolean('is_selesai')->default(false);
                $t->date('tanggal_selesai')->nullable();
                $this->posted($t);
                $t->timestamps();
                $t->unique(['company_id', 'nomor']);
            });
            Schema::create('work_order_materials', function (Blueprint $t) {
                $this->line($t, 'work_order_id');
                $t->unsignedBigInteger('item_id');
                $t->unsignedBigInteger('warehouse_id');
                $t->string('deskripsi', 500)->nullable();
                $t->decimal('qty', 18, 4);
                $t->decimal('nilai', 19, 4)->default(0);
            });
        }

        if (! Schema::hasTable('work_order_additions')) {
            Schema::create('work_order_additions', function (Blueprint $t) {
                $this->head($t);
                $t->unsignedBigInteger('work_order_id')->index();
                $t->date('tanggal');
                $t->string('memo', 500)->nullable();
                $this->posted($t);
                $t->timestamps();
                $t->unique(['company_id', 'nomor']);
            });
            Schema::create('work_order_addition_lines', function (Blueprint $t) {
                $this->line($t, 'work_order_addition_id');
                $t->unsignedBigInteger('item_id');
                $t->unsignedBigInteger('warehouse_id');
                $t->string('deskripsi', 500)->nullable();
                $t->decimal('qty', 18, 4);
                $t->decimal('nilai', 19, 4)->default(0);
            });
        }

        if (! Schema::hasTable('work_order_completions')) {
            Schema::create('work_order_completions', function (Blueprint $t) {
                $this->head($t);
                $t->unsignedBigInteger('work_order_id')->index();
                $t->date('tanggal');
                $t->unsignedBigInteger('warehouse_id');
                $t->decimal('qty_hasil', 18, 4);
                $t->decimal('harga_satuan', 19, 4)->default(0);
                $t->decimal('nilai', 19, 4)->default(0);
                $t->string('memo', 500)->nullable();
                $this->posted($t);
                $t->timestamps();
                $t->unique(['company_id', 'nomor']);
            });
        }
    }

    public function down(): void
    {
        foreach (['work_order_completions', 'work_order_addition_lines', 'work_order_additions', 'work_order_materials', 'work_orders', 'payment_order_lines', 'payment_orders', 'item_request_lines', 'item_requests'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
