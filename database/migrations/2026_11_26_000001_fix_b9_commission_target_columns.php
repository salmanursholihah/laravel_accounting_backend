<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Menyamakan commission_rules dan sales_targets dengan B9MasterController. Aman dijalankan ulang. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('commission_rules')) {
            Schema::table('commission_rules', function (Blueprint $t) {
                if (! Schema::hasColumn('commission_rules', 'nama')) $t->string('nama', 150)->default('');
                if (! Schema::hasColumn('commission_rules', 'saat')) $t->string('saat', 20)->default('posted');
                if (! Schema::hasColumn('commission_rules', 'berlaku_dari')) $t->date('berlaku_dari')->nullable();
                if (! Schema::hasColumn('commission_rules', 'berlaku_sampai')) $t->date('berlaku_sampai')->nullable();
            });
            DB::statement("ALTER TABLE commission_rules MODIFY dasar VARCHAR(20) NOT NULL DEFAULT 'dpp'");
            DB::table('commission_rules')->where('dasar', 'faktur_lunas')->update(['saat' => 'lunas', 'dasar' => 'dpp']);
            DB::table('commission_rules')->where('dasar', 'faktur_posted')->update(['saat' => 'posted', 'dasar' => 'dpp']);
            DB::statement('ALTER TABLE commission_rules MODIFY persen DECIMAL(9,6) NOT NULL');
            DB::statement("UPDATE commission_rules SET nama = CONCAT('Aturan ', id) WHERE nama = ''");
        }

        if (Schema::hasTable('sales_targets')) {
            Schema::table('sales_targets', function (Blueprint $t) {
                if (! Schema::hasColumn('sales_targets', 'nama')) $t->string('nama', 150)->default('');
                if (! Schema::hasColumn('sales_targets', 'periode_awal')) $t->date('periode_awal')->nullable();
                if (! Schema::hasColumn('sales_targets', 'periode_akhir')) $t->date('periode_akhir')->nullable();
                if (! Schema::hasColumn('sales_targets', 'dasar')) $t->string('dasar', 20)->default('dpp');
                if (! Schema::hasColumn('sales_targets', 'is_aktif')) $t->boolean('is_aktif')->default(true);
            });
            if (Schema::hasColumn('sales_targets', 'periode_mulai')) {
                DB::statement('UPDATE sales_targets SET periode_awal = periode_mulai, periode_akhir = periode_selesai WHERE periode_awal IS NULL');
                DB::statement('ALTER TABLE sales_targets MODIFY periode_mulai DATE NULL, MODIFY periode_selesai DATE NULL');
            }
            if (Schema::hasColumn('sales_targets', 'nama_tim')) {
                DB::statement('ALTER TABLE sales_targets MODIFY nama_tim VARCHAR(100) NULL');
                DB::statement("UPDATE sales_targets SET nama = COALESCE(NULLIF(nama_tim, ''), CONCAT('Target ', id)) WHERE nama = ''");
            }
        }
    }

    public function down(): void
    {
        // sengaja kosong: perubahan ini hanya menambah kolom dan melonggarkan tipe
    }
};
