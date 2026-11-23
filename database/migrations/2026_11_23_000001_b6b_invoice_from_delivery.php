<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** B6b: Faktur Penjualan dari Pengiriman. Semua kolom dijaga hasColumn agar aman bila sebagian sudah ada di skema Anda. */
return new class extends Migration {
    public function up(): void
    {
        $add = function (string $table, string $col, callable $def) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, $col)) {
                Schema::table($table, fn (Blueprint $t) => $def($t));
            }
        };

        $add('sales_deliveries_lines', 'qty_ditagih', fn ($t) => $t->decimal('qty_ditagih', 18, 4)->default(0));
        $add('sales_deliveries_lines', 'hpp_nilai', fn ($t) => $t->decimal('hpp_nilai', 19, 4)->default(0));
        $add('sales_deliveries_lines', 'hpp_ditagih', fn ($t) => $t->decimal('hpp_ditagih', 19, 4)->default(0));
        $add('sales_deliveries', 'status_faktur', fn ($t) => $t->string('status_faktur', 12)->default('belum'));
        $add('sales_orders_lines', 'qty_ditagih', fn ($t) => $t->decimal('qty_ditagih', 18, 4)->default(0));
        $add('sales_invoices_lines', 'delivery_line_id', fn ($t) => $t->unsignedBigInteger('delivery_line_id')->nullable()->index());
        $add('sales_invoices_lines', 'so_line_id', fn ($t) => $t->unsignedBigInteger('so_line_id')->nullable());
        $add('sales_invoices_lines', 'hpp_kirim', fn ($t) => $t->decimal('hpp_kirim', 19, 4)->default(0));
    }

    public function down(): void
    {
        foreach ([['sales_deliveries_lines', ['qty_ditagih', 'hpp_nilai', 'hpp_ditagih']], ['sales_deliveries', ['status_faktur']], ['sales_orders_lines', ['qty_ditagih']], ['sales_invoices_lines', ['delivery_line_id', 'so_line_id', 'hpp_kirim']]] as [$tbl, $cols]) {
            foreach ($cols as $c) {
                if (Schema::hasColumn($tbl, $c)) {
                    Schema::table($tbl, fn (Blueprint $t) => $t->dropColumn($c));
                }
            }
        }
    }
};
