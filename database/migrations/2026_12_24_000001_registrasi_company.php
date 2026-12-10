<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registrasi ke company yang sudah ada (Jalur B/C).
 * Hanya MENAMBAH kolom; semua default menjaga perilaku lama (user/anggota lama tetap aktif).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $t) {
            if (! Schema::hasColumn('companies', 'kode_pendaftaran')) {
                $t->string('kode_pendaftaran', 12)->nullable()->unique('uq_companies_kode_pendaftaran');
            }
            if (! Schema::hasColumn('companies', 'izinkan_daftar_mandiri')) {
                $t->boolean('izinkan_daftar_mandiri')->default(false);
            }
        });

        Schema::table('company_users', function (Blueprint $t) {
            if (! Schema::hasColumn('company_users', 'persetujuan')) {
                // disetujui | menunggu | ditolak. Default 'disetujui' agar anggota lama tidak berubah.
                $t->string('persetujuan', 10)->default('disetujui');
            }
            if (! Schema::hasColumn('company_users', 'disetujui_oleh')) {
                $t->unsignedBigInteger('disetujui_oleh')->nullable();
            }
            if (! Schema::hasColumn('company_users', 'disetujui_pada')) {
                $t->dateTime('disetujui_pada')->nullable();
            }
        });

        Schema::table('users', function (Blueprint $t) {
            if (! Schema::hasColumn('users', 'email_verifikasi_dikirim_pada')) {
                $t->dateTime('email_verifikasi_dikirim_pada')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            if (Schema::hasColumn('users', 'email_verifikasi_dikirim_pada')) {
                $t->dropColumn('email_verifikasi_dikirim_pada');
            }
        });

        Schema::table('company_users', function (Blueprint $t) {
            foreach (['persetujuan', 'disetujui_oleh', 'disetujui_pada'] as $c) {
                if (Schema::hasColumn('company_users', $c)) {
                    $t->dropColumn($c);
                }
            }
        });

        Schema::table('companies', function (Blueprint $t) {
            if (Schema::hasColumn('companies', 'kode_pendaftaran')) {
                $t->dropUnique('uq_companies_kode_pendaftaran');
                $t->dropColumn('kode_pendaftaran');
            }
            if (Schema::hasColumn('companies', 'izinkan_daftar_mandiri')) {
                $t->dropColumn('izinkan_daftar_mandiri');
            }
        });
    }
};
