<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** B21: NIK, nama kontak, dan ponsel pada kontak (dipakai Pelanggan dan Pemasok). Aman dijalankan ulang. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['nik' => 16, 'nama_kontak' => 150, 'ponsel' => 30] as $kolom => $panjang) {
            if (! Schema::hasColumn('contacts', $kolom)) {
                Schema::table('contacts', fn (Blueprint $t) => $t->string($kolom, $panjang)->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (['nik', 'nama_kontak', 'ponsel'] as $kolom) {
            if (Schema::hasColumn('contacts', $kolom)) {
                Schema::table('contacts', fn (Blueprint $t) => $t->dropColumn($kolom));
            }
        }
    }
};
