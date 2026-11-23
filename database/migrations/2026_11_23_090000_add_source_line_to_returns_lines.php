<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** B2: baris retur menunjuk baris faktur asal (batas qty retur per baris, harga/diskon/pajak diambil dari faktur). */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['sales_returns_lines', 'purchase_returns_lines'] as $t) {
            if (! Schema::hasColumn($t, 'source_line_id')) {
                Schema::table($t, function (Blueprint $table) use ($t) {
                    $table->unsignedBigInteger('source_line_id')->nullable()->after('line_no');
                    $table->index(['company_id', 'source_line_id'], 'idx_' . $t . '_src');
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['sales_returns_lines', 'purchase_returns_lines'] as $t) {
            if (Schema::hasColumn($t, 'source_line_id')) {
                Schema::table($t, function (Blueprint $table) use ($t) {
                    $table->dropIndex('idx_' . $t . '_src');
                    $table->dropColumn('source_line_id');
                });
            }
        }
    }
};
