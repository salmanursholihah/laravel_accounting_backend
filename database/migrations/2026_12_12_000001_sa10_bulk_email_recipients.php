<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** SA-10: log pengiriman email massal per penerima. Hanya status; tanpa isi email, tanpa alamat utuh (alamat tersamar + hash berkunci). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_bulk_email_recipients', function (Blueprint $t) {
            $t->charset = 'utf8mb4';
            $t->collation = 'utf8mb4_0900_ai_ci';
            $t->id();
            $t->unsignedBigInteger('bulk_email_id');
            $t->char('email_hash', 64)->comment('HMAC-SHA256 alamat huruf kecil dengan APP_KEY; mencegah ganda, bukan untuk ditampilkan');
            $t->string('email_tersamar', 120)->comment('contoh: o***@contoh.test');
            $t->string('status', 10)->comment('terkirim|gagal');
            $t->string('galat_kelas', 80)->nullable()->comment('nama kelas galat saja, tanpa pesan');
            $t->dateTime('diproses_pada');
            $t->timestamps();
            $t->unique(['bulk_email_id', 'email_hash'], 'uq_pber_mail_hash');
            $t->index(['bulk_email_id', 'status'], 'ix_pber_mail_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_bulk_email_recipients');
    }
};
