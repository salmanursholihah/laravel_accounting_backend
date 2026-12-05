<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** SA-13: templat email sistem untuk undangan pengguna dan reset kata sandi. Aman diulang: hanya menyisipkan kode yang belum ada. */
return new class extends Migration
{
    private const KODE = ['undangan_pengguna', 'reset_sandi'];

    public function up(): void
    {
        $now = now();
        foreach (self::KODE as $kode) {
            $tpl = config("comms.templates.$kode");
            if ($tpl && ! DB::table('platform_email_templates')->where('kode', $kode)->exists()) {
                DB::table('platform_email_templates')->insert([
                    'kode' => $kode, 'nama' => $tpl['nama'], 'subjek' => $tpl['subjek'], 'isi' => $tpl['isi'],
                    'variabel_json' => json_encode($tpl['variabel']), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('platform_email_templates')->whereIn('kode', self::KODE)->delete();
    }
};
