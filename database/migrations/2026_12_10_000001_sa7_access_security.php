<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SA-7: daftar IP yang diizinkan untuk /platform. Tabel baru saja; status aktif disimpan di platform_state. Bisa di-rollback. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_ip_allowlist', function (Blueprint $t) {
            $t->charset = 'utf8mb4';
            $t->collation = 'utf8mb4_0900_ai_ci';
            $t->id();
            $t->string('cidr', 64)->unique('uq_pia_cidr');
            $t->string('label', 120)->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->dateTime('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_ip_allowlist');
    }
};
