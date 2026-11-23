<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_receipts_lines', function (Blueprint $t) {
            $t->decimal('qty_ditagih', 18, 4)->default(0)->after('qty_sisa');
        });
        Schema::table('purchase_invoices_lines', function (Blueprint $t) {
            $t->unsignedBigInteger('goods_receipt_line_id')->nullable()->after('warehouse_id');
            $t->index(['goods_receipt_line_id'], 'idx_pil_gr_line');
        });
    }

    public function down(): void
    {
        Schema::table('purchase_invoices_lines', function (Blueprint $t) {
            $t->dropIndex('idx_pil_gr_line');
            $t->dropColumn('goods_receipt_line_id');
        });
        Schema::table('goods_receipts_lines', function (Blueprint $t) {
            $t->dropColumn('qty_ditagih');
        });
    }
};
