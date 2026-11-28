<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 5b: kolom 2FA (TOTP) pada users.
 * Migrasi awal hanya menulis di komentar bahwa kolom ini "sudah ada dari Fortify", padahal tidak ada migrasinya.
 * Tiap kolom dicek dulu, jadi aman dijalankan di database yang sebagian kolomnya sudah ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'two_factor_secret')) {
                $table->text('two_factor_secret')->nullable()->comment('Rahasia TOTP, terenkripsi (Crypt)');
            }
            if (! Schema::hasColumn('users', 'two_factor_recovery_codes')) {
                $table->text('two_factor_recovery_codes')->nullable()->comment('JSON hash HMAC kode pemulihan sekali pakai');
            }
            if (! Schema::hasColumn('users', 'two_factor_confirmed_at')) {
                $table->timestamp('two_factor_confirmed_at')->nullable()->comment('Terisi bila 2FA aktif dan sudah dikonfirmasi');
            }
            if (! Schema::hasColumn('users', 'two_factor_last_step')) {
                $table->unsignedBigInteger('two_factor_last_step')->nullable()->comment('Langkah waktu TOTP terakhir yang dipakai (anti pakai ulang)');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach (['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'two_factor_last_step'] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
