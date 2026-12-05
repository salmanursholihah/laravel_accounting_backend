<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** B22: Reservasi stok untuk Pesanan Penjualan (satu reservasi per baris pesanan). Aman dijalankan ulang. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stock_reservations')) {
            return;
        }
        Schema::create('stock_reservations', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('company_id');
            $t->unsignedBigInteger('sales_order_id');
            $t->unsignedBigInteger('sales_order_line_id');
            $t->unsignedBigInteger('item_id');
            $t->unsignedBigInteger('warehouse_id');
            $t->decimal('qty', 18, 4);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'sales_order_line_id'], 'uq_stock_res_line');
            $t->index(['company_id', 'item_id', 'warehouse_id'], 'idx_stock_res_item_wh');
            $t->index(['company_id', 'sales_order_id'], 'idx_stock_res_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_reservations');
    }
};
