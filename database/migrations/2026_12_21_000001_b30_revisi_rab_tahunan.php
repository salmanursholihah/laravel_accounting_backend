<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B30 tahap 5: revisi RAB Tahunan yang sudah final.
 *  - budget_requests.revisi_dari_id     : RAB Tahunan yang direvisi. UNIQUE: satu RAB Tahunan hanya punya satu revisi (revisi yang ditolak diubah, bukan dibuat ulang).
 *  - budget_requests.revisi_ke          : 0 = RAB asli, 1 = revisi pertama, dst.
 *  - budget_requests.digantikan_oleh_id : diisi saat revisi final; RAB lama tetap berstatus disetujui (arsip) tetapi tidak lagi menjadi acuan.
 *  - budget_request_items.sumber_item_id: item RAB lama yang disalin ke item revisi; dipakai memindahkan RAB Bulanan ke item revisi.
 * Tidak mengubah kolom status, jadi aman untuk data yang sudah ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('budget_requests', function (Blueprint $t) {
            if (! Schema::hasColumn('budget_requests', 'revisi_dari_id')) {
                $t->unsignedBigInteger('revisi_dari_id')->nullable();
                $t->unique('revisi_dari_id', 'uq_br_revisi_dari');
            }
            if (! Schema::hasColumn('budget_requests', 'revisi_ke')) {
                $t->unsignedSmallInteger('revisi_ke')->default(0);
            }
            if (! Schema::hasColumn('budget_requests', 'digantikan_oleh_id')) {
                $t->unsignedBigInteger('digantikan_oleh_id')->nullable();
            }
        });

        Schema::table('budget_request_items', function (Blueprint $t) {
            if (! Schema::hasColumn('budget_request_items', 'sumber_item_id')) {
                $t->unsignedBigInteger('sumber_item_id')->nullable()->index('idx_bri_sumber');
            }
        });
    }

    public function down(): void
    {
        Schema::table('budget_request_items', function (Blueprint $t) {
            if (Schema::hasColumn('budget_request_items', 'sumber_item_id')) {
                $t->dropIndex('idx_bri_sumber');
                $t->dropColumn('sumber_item_id');
            }
        });
        Schema::table('budget_requests', function (Blueprint $t) {
            if (Schema::hasColumn('budget_requests', 'revisi_dari_id')) {
                $t->dropUnique('uq_br_revisi_dari');
            }
            foreach (['revisi_dari_id', 'revisi_ke', 'digantikan_oleh_id'] as $c) {
                if (Schema::hasColumn('budget_requests', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
