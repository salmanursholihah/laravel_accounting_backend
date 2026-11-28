<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B18: kolom tambahan untuk VA/QRIS Midtrans (payment_gateway_transactions) dan e-Commerce toko sendiri
 * (ecommerce_connections, ecommerce_orders). Tabel virtual_accounts dan check_ins dipakai apa adanya. Aman dijalankan ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_gateway_transactions', function (Blueprint $t) {
            foreach ([
                'channel' => fn () => $t->string('channel', 10)->nullable(),          // null/link | va | qris
                'bank' => fn () => $t->string('bank', 20)->nullable(),
                'va_number' => fn () => $t->string('va_number', 40)->nullable(),
                'qr_string' => fn () => $t->text('qr_string')->nullable(),
                'qr_url' => fn () => $t->text('qr_url')->nullable(),
                'kadaluarsa_pada' => fn () => $t->dateTime('kadaluarsa_pada')->nullable(),
            ] as $col => $add) {
                if (! Schema::hasColumn('payment_gateway_transactions', $col)) {
                    $add();
                }
            }
        });

        Schema::table('ecommerce_connections', function (Blueprint $t) {
            foreach ([
                'nama' => fn () => $t->string('nama', 120)->nullable(),
                'contact_id' => fn () => $t->unsignedBigInteger('contact_id')->nullable(),   // pelanggan bawaan untuk pesanan toko
                'token_hash' => fn () => $t->char('token_hash', 64)->nullable(),             // sha256 dari rahasia kunci API
                'token_hint' => fn () => $t->string('token_hint', 8)->nullable(),            // 4 karakter terakhir, untuk dikenali
            ] as $col => $add) {
                if (! Schema::hasColumn('ecommerce_connections', $col)) {
                    $add();
                }
            }
        });

        Schema::table('ecommerce_orders', function (Blueprint $t) {
            if (! Schema::hasColumn('ecommerce_orders', 'payload_json')) {
                $t->longText('payload_json')->nullable();
            }
            if (! Schema::hasColumn('ecommerce_orders', 'total')) {
                $t->decimal('total', 19, 4)->nullable();
            }
        });
    }

    public function down(): void
    {
        // sengaja kosong
    }
};
