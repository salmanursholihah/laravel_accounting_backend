<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Pengiriman Pesanan menggerakkan stok dan jurnal (Tahap 3), jadi memakai siklus akuntansi draft -> posted -> void. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE sales_deliveries MODIFY status ENUM('draft','pending_approval','posted','void','open','partial','closed','canceled') NOT NULL DEFAULT 'draft'");
        Schema::table('sales_deliveries', function (Blueprint $t) {
            $t->unsignedBigInteger('journal_id')->nullable()->after('memo');
            $t->unsignedBigInteger('diposting_oleh')->nullable()->after('journal_id');
            $t->dateTime('diposting_pada')->nullable()->after('diposting_oleh');
            $t->unsignedBigInteger('void_oleh')->nullable()->after('diposting_pada');
            $t->dateTime('void_pada')->nullable()->after('void_oleh');
            $t->string('alasan_void', 500)->nullable()->after('void_pada');
        });
        Schema::table('sales_deliveries_lines', function (Blueprint $t) {
            $t->unsignedBigInteger('so_line_id')->nullable()->after('sales_delivery_id');
            $t->index(['so_line_id'], 'idx_sdl_so_line');
        });
    }

    public function down(): void
    {
        Schema::table('sales_deliveries_lines', function (Blueprint $t) {
            $t->dropIndex('idx_sdl_so_line');
            $t->dropColumn('so_line_id');
        });
        Schema::table('sales_deliveries', function (Blueprint $t) {
            $t->dropColumn(['journal_id', 'diposting_oleh', 'diposting_pada', 'void_oleh', 'void_pada', 'alasan_void']);
        });
        DB::statement("ALTER TABLE sales_deliveries MODIFY status ENUM('draft','open','partial','closed','canceled') NOT NULL DEFAULT 'draft'");
    }
};
