<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SA-13 (bagian langganan): tagihan langganan yang dibayar perusahaan lewat Midtrans platform.
 * Hanya tabel baru; tidak menyentuh tabel tenant atau langganan SA-2 (langganan tetap diubah lewat baris baru di company_subscriptions).
 * Nama paket, harga, dan masa aktif disalin ke tagihan supaya perubahan paket oleh Super Admin tidak mengubah tagihan yang sudah terbit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('platform_subscription_invoices'); // sisa percobaan gagal (DDL MySQL tidak bisa di-rollback)

        Schema::create('platform_subscription_invoices', function (Blueprint $t) {
            $t->charset = 'utf8mb4';
            $t->collation = 'utf8mb4_0900_ai_ci';
            $t->id();
            $t->string('order_id', 50)->unique('uq_psi_order');
            $t->unsignedBigInteger('company_id');
            $t->unsignedBigInteger('plan_id');
            $t->string('plan_kode', 30);
            $t->string('plan_nama', 80);
            $t->unsignedBigInteger('jumlah')->comment('Rupiah utuh (gross_amount Midtrans)');
            $t->unsignedInteger('durasi_hari');
            $t->string('status', 10)->default('pending')->comment('pending | paid | expired | canceled | failed');
            $t->string('snap_token', 100)->nullable();
            $t->string('payment_url', 500)->nullable();
            $t->string('transaction_id', 64)->nullable();
            $t->string('payment_type', 40)->nullable();
            $t->dateTime('dibayar_pada')->nullable();
            $t->unsignedBigInteger('subscription_id')->nullable()->comment('baris company_subscriptions yang dibuat oleh pembayaran ini');
            $t->string('catatan', 255)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'id'], 'idx_psi_company');
            $t->index(['status', 'id'], 'idx_psi_status');
            $t->foreign('company_id', 'fk_psi_company')->references('id')->on('companies')->restrictOnDelete();
            $t->foreign('plan_id', 'fk_psi_plan')->references('id')->on('platform_plans')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE `platform_subscription_invoices` ADD CONSTRAINT `chk_psi_status` CHECK (status IN ('pending','paid','expired','canceled','failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_subscription_invoices');
    }
};
