<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** 7D-3b3: aset lama (diperoleh sebelum tanggal mulai pembukuan) membawa akumulasi penyusutan awal. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->decimal('akumulasi_awal', 19, 4)->nullable()->comment('Akumulasi penyusutan per akhir bulan sebelum bulan mulai pembukuan; null = bukan aset lama');
            $table->unsignedSmallInteger('bulan_susut_awal')->default(0)->comment('Jumlah bulan yang sudah disusutkan sebelum pembukuan; 0 = bukan aset lama');
        });
    }

    public function down(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->dropColumn(['akumulasi_awal', 'bulan_susut_awal']);
        });
    }
};
