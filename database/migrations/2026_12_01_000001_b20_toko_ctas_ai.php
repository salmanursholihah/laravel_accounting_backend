<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B20: pengaturan e-Faktur Coretax (NITKU penjual), konfigurasi Analisa AI (kunci API terenkripsi) dan log pertanyaan AI.
 * Aman dijalankan ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ctas_settings')) {
            Schema::create('ctas_settings', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->unique();
                $t->string('nitku', 22)->nullable();            // NPWP 16 digit + 6 digit kode cabang; kosong = NPWP + 000000
                $t->dateTime('created_at')->nullable();
                $t->dateTime('updated_at')->nullable();
            });
        }

        if (! Schema::hasTable('ai_configs')) {
            Schema::create('ai_configs', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id')->unique();
                $t->text('api_key_terenkripsi')->nullable();
                $t->string('model', 60)->default('claude-sonnet-5-5');
                $t->string('status', 10)->default('nonaktif');   // aktif | nonaktif
                $t->boolean('kirim_nama')->default(false);       // false = nama pelanggan dianonimkan sebelum dikirim
                $t->dateTime('created_at')->nullable();
                $t->dateTime('updated_at')->nullable();
            });
        }

        if (! Schema::hasTable('ai_queries')) {
            Schema::create('ai_queries', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('company_id');
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('pertanyaan', 500);
                $t->longText('jawaban')->nullable();
                $t->string('status', 10);                        // berhasil | gagal
                $t->string('galat', 500)->nullable();
                $t->string('model', 60)->nullable();
                $t->dateTime('created_at');
                $t->index(['company_id', 'id'], 'idx_ai_queries_company');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_queries');
        Schema::dropIfExists('ai_configs');
        Schema::dropIfExists('ctas_settings');
    }
};
