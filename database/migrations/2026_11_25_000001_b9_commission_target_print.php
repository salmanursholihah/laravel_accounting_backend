<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** B9: Komisi, Target, Desain Cetakan. Aman dijalankan ulang. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales_invoices') && ! Schema::hasColumn('sales_invoices', 'salesperson_id')) {
            Schema::table('sales_invoices', fn (Blueprint $t) => $t->unsignedBigInteger('salesperson_id')->nullable()->index());
        }
        if (! Schema::hasTable('commission_rules')) {
            Schema::create('commission_rules', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->string('nama', 150);
                $t->unsignedBigInteger('salesperson_id')->nullable();
                $t->string('dasar', 20)->default('dpp');
                $t->string('saat', 20)->default('posted');
                $t->decimal('persen', 9, 6);
                $t->date('berlaku_dari')->nullable();
                $t->date('berlaku_sampai')->nullable();
                $t->boolean('is_aktif')->default(true);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('commission_records')) {
            Schema::create('commission_records', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->unsignedBigInteger('sales_invoice_id');
                $t->unsignedBigInteger('salesperson_id')->index();
                $t->unsignedBigInteger('commission_rule_id');
                $t->date('tanggal');
                $t->decimal('dasar_nominal', 19, 4);
                $t->decimal('persen', 9, 6);
                $t->decimal('nominal', 19, 4);
                $t->string('status', 20)->default('terhitung');
                $t->timestamps();
                $t->unique(['company_id', 'sales_invoice_id']);
            });
        }
        if (! Schema::hasTable('sales_targets')) {
            Schema::create('sales_targets', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->string('nama', 150);
                $t->date('periode_awal');
                $t->date('periode_akhir');
                $t->unsignedBigInteger('salesperson_id')->nullable();
                $t->string('dasar', 20)->default('dpp');
                $t->decimal('nilai_target', 19, 4);
                $t->boolean('is_aktif')->default(true);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('print_templates')) {
            Schema::create('print_templates', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->string('doc_type', 40);
                $t->string('nama', 150);
                $t->string('ukuran_kertas', 20)->default('A4');
                $t->string('orientasi', 20)->default('portrait');
                $t->json('layout_json')->nullable();
                $t->boolean('is_default')->default(false);
                $t->boolean('is_aktif')->default(true);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->unsignedBigInteger('updated_by')->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'doc_type', 'nama']);
            });
        }
    }

    public function down(): void
    {
        foreach (['print_templates', 'sales_targets', 'commission_records', 'commission_rules'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
