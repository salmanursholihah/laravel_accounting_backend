<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Menyamakan commission_records dengan CommissionService. Aman dijalankan ulang. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commission_records')) {
            return;
        }
        Schema::table('commission_records', function (Blueprint $t) {
            if (! Schema::hasColumn('commission_records', 'commission_rule_id')) $t->unsignedBigInteger('commission_rule_id')->nullable();
            if (! Schema::hasColumn('commission_records', 'tanggal')) $t->date('tanggal')->nullable()->index();
            if (! Schema::hasColumn('commission_records', 'dasar_nominal')) $t->decimal('dasar_nominal', 19, 4)->default(0);
            if (! Schema::hasColumn('commission_records', 'persen')) $t->decimal('persen', 9, 6)->default(0);
        });
    }

    public function down(): void
    {
        // sengaja kosong: hanya menambah kolom
    }
};