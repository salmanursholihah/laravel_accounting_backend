<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Konten halaman depan (landing) yang diatur Super Admin. Satu baris per bagian (kunci).
 * Tanpa baris = memakai bawaan di LandingContent::defaults(), jadi tabel boleh kosong dan "kembalikan ke bawaan" cukup menghapus baris.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_landing', function (Blueprint $t) {
            $t->string('kunci', 30)->primary();
            $t->boolean('aktif')->default(true);
            $t->unsignedSmallInteger('urutan')->default(0);
            $t->json('isi')->nullable();
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_landing');
    }
};
