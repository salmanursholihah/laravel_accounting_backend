<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menyamakan tabel Midtrans (migrasi Tahap 9) dengan service B10. Migrasi B10 hanya membuat tabel bila belum ada, jadi
 * kolom status yang masih enum lama tidak pernah berubah. Di sini status dibuat VARCHAR (service memakai pending/paid/expire/
 * cancel/deny/perlu_tinjauan dan aktif/nonaktif) dan nilai enum lama dipetakan. Nama kolom tidak diubah; service yang menyesuaikan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        if (Schema::hasTable('payment_gateway_transactions')) {
            DB::statement("ALTER TABLE payment_gateway_transactions MODIFY status VARCHAR(20) NOT NULL DEFAULT 'pending'");
            foreach (['menunggu' => 'pending', 'dibayar' => 'paid', 'kedaluwarsa' => 'expire', 'batal' => 'cancel', 'ditolak' => 'deny'] as $old => $new) {
                DB::table('payment_gateway_transactions')->where('status', $old)->update(['status' => $new]);
            }
        }

        if (Schema::hasTable('integration_configs')) {
            DB::statement("ALTER TABLE integration_configs MODIFY status VARCHAR(15) NOT NULL DEFAULT 'nonaktif'");
            foreach (['active' => 'aktif', 'inactive' => 'nonaktif', 'error' => 'nonaktif'] as $old => $new) {
                DB::table('integration_configs')->where('status', $old)->update(['status' => $new]);
            }
        }
    }

    public function down(): void
    {
        // sengaja kosong: pemetaan nilai tidak dibalik
    }
};
