<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** B5: penunjuk baris PO pada baris Penerimaan Barang (tabel asal tidak punya). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_receipts_lines', function (Blueprint $t) {
            $t->unsignedBigInteger('po_line_id')->nullable()->after('goods_receipt_id');
            $t->index(['po_line_id'], 'idx_grl_po_line');
        });
    }

    public function down(): void
    {
        Schema::table('goods_receipts_lines', function (Blueprint $t) {
            $t->dropIndex('idx_grl_po_line');
            $t->dropColumn('po_line_id');
        });
    }
};
