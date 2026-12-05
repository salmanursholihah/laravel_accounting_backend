<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SA-5: satu baris (id=1) berisi nama aplikasi, warna, dan logo platform. Logo disimpan base64 di database (tanpa storage:link). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_branding', function (Blueprint $t) {
            $t->unsignedTinyInteger('id')->primary();
            $t->string('app_nama', 40);
            $t->char('warna_utama', 7);
            $t->char('warna_aksen', 7);
            $t->char('warna_rail', 7);
            $t->string('logo_mime', 30)->nullable();
            $t->longText('logo_data')->nullable()->comment('base64; png/jpeg/webp, maks 512 KB');
            $t->unsignedInteger('logo_versi')->default(0);
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_branding');
    }
};
