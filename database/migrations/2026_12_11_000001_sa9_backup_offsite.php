<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * SA-9: status salinan backup di luar server dan penanda uji restore sungguhan, pada riwayat backup yang sudah ada.
 * Hanya menambah kolom (nullable) ke platform_backup_runs; aman diulang dan bisa di-rollback.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_backup_runs', function (Blueprint $t) {
            if (! Schema::hasColumn('platform_backup_runs', 'salinan_status')) {
                $t->string('salinan_status', 10)->nullable()->comment('null=tidak dipakai|berjalan|sukses|gagal');
            }
            if (! Schema::hasColumn('platform_backup_runs', 'salinan_disk')) {
                $t->string('salinan_disk', 40)->nullable()->comment('nama disk filesystem, bukan kredensial');
            }
            if (! Schema::hasColumn('platform_backup_runs', 'salinan_label')) {
                $t->string('salinan_label', 190)->nullable();
            }
            if (! Schema::hasColumn('platform_backup_runs', 'salinan_pesan')) {
                $t->string('salinan_pesan', 300)->nullable();
            }
            if (! Schema::hasColumn('platform_backup_runs', 'salinan_pada')) {
                $t->dateTime('salinan_pada')->nullable();
            }
            if (! Schema::hasColumn('platform_backup_runs', 'uji_tipe')) {
                $t->string('uji_tipe', 10)->nullable()->comment('uji_restore: berkas|sungguhan');
            }
        });
    }

    public function down(): void
    {
        Schema::table('platform_backup_runs', function (Blueprint $t) {
            foreach (['salinan_status', 'salinan_disk', 'salinan_label', 'salinan_pesan', 'salinan_pada', 'uji_tipe'] as $c) {
                if (Schema::hasColumn('platform_backup_runs', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
