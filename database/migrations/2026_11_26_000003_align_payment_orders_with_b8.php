<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menyelaraskan tabel payment_orders (dibuat migrasi 2026_11_16_080126 dengan skema awal) dengan yang dipakai PaymentOrderService
 * (migrasi B8 melewatinya karena tabelnya sudah ada). Perbedaan: kolom rekening_id dan dieksekusi_pada belum ada, tanggal wajib diisi
 * padahal service hanya menulis tanggal_rencana, status belum mengenal 'executed', dan tabel baris bernama payment_orders_lines
 * (tanpa contact_id dan purchase_payment_id) sedangkan model memakai payment_order_lines. Aman dijalankan ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payment_orders')) {
            Schema::table('payment_orders', function (Blueprint $t) {
                if (! Schema::hasColumn('payment_orders', 'rekening_id')) {
                    $t->unsignedBigInteger('rekening_id')->nullable()->after('tanggal_rencana');
                }
                if (! Schema::hasColumn('payment_orders', 'dieksekusi_pada')) {
                    $t->dateTime('dieksekusi_pada')->nullable();
                }
            });

            if (DB::getDriverName() === 'mysql') {
                if (Schema::hasColumn('payment_orders', 'tanggal')) {
                    DB::statement('ALTER TABLE payment_orders MODIFY tanggal DATE NULL');
                }
                $type = (string) (DB::selectOne("SELECT COLUMN_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_orders' AND COLUMN_NAME = 'status'")->t ?? '');
                if (str_starts_with(strtolower($type), 'enum(') && ! str_contains($type, "'executed'")) {
                    DB::statement("ALTER TABLE payment_orders MODIFY status ENUM('draft','open','partial','closed','canceled','executed') NOT NULL DEFAULT 'draft'");
                }
            }
        }

        if (! Schema::hasTable('payment_order_lines')) {
            Schema::create('payment_order_lines', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->unsignedBigInteger('payment_order_id')->index();
                $t->unsignedInteger('line_no');
                $t->unsignedBigInteger('purchase_invoice_id');
                $t->unsignedBigInteger('contact_id');
                $t->decimal('nominal', 19, 4);
                $t->unsignedBigInteger('purchase_payment_id')->nullable();
            });
        }
    }

    public function down(): void
    {
        // Sengaja kosong: perubahan bersifat penyelarasan dan tidak aman dibalik tanpa kehilangan data.
    }
};
