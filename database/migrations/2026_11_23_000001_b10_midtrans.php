<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** B10: tabel integrasi. Dibuat hanya bila belum ada; bila sudah ada dari migrasi Tahap 9, kolom yang kurang ditambahkan. */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('integration_configs')) {
            Schema::create('integration_configs', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->string('provider', 30);
                $t->longText('credential_terenkripsi')->nullable();
                $t->string('mode', 10)->default('sandbox');
                $t->string('status', 15)->default('nonaktif');
                $t->unsignedBigInteger('bank_account_id')->nullable();
                $t->timestamps();
                $t->unique(['company_id', 'provider']);
            });
        } elseif (! Schema::hasColumn('integration_configs', 'bank_account_id')) {
            Schema::table('integration_configs', fn (Blueprint $t) => $t->unsignedBigInteger('bank_account_id')->nullable());
        }

        if (! Schema::hasTable('payment_gateway_transactions')) {
            Schema::create('payment_gateway_transactions', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->index();
                $t->string('provider', 30);
                $t->string('order_id', 64);
                $t->unsignedBigInteger('invoice_id')->index();
                $t->decimal('nominal', 19, 4);
                $t->string('metode', 40)->nullable();
                $t->string('status', 20)->default('pending'); // pending|paid|expire|cancel|deny|perlu_tinjauan
                $t->text('payment_url')->nullable();
                $t->longText('payload_json')->nullable();
                $t->unsignedBigInteger('receipt_id')->nullable();
                $t->text('error')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->unique(['provider', 'order_id']);
            });
        } else {
            Schema::table('payment_gateway_transactions', function (Blueprint $t) {
                foreach (['payment_url' => 'text', 'error' => 'text', 'created_by' => 'unsignedBigInteger'] as $col => $type) {
                    if (! Schema::hasColumn('payment_gateway_transactions', $col)) {
                        $t->{$type}($col)->nullable();
                    }
                }
            });
        }

        if (! Schema::hasTable('webhook_events')) {
            Schema::create('webhook_events', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->nullable()->index();
                $t->string('provider', 30);
                $t->string('external_id', 80);
                $t->string('status', 30);
                $t->boolean('signature_valid')->default(true);
                $t->string('status_proses', 15)->default('diterima'); // diterima|selesai|gagal
                $t->longText('payload')->nullable();
                $t->timestamp('diterima_pada')->nullable();
                $t->timestamps();
                $t->unique(['provider', 'external_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        // sengaja kosong: tabel integrasi tidak dihapus otomatis
    }
};
