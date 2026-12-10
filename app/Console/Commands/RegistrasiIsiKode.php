<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Backfill kode_pendaftaran untuk company yang belum punya. Idempotent:
 * company yang sudah punya kode tidak disentuh, aman dijalankan berulang.
 */
class RegistrasiIsiKode extends Command
{
    protected $signature = 'registrasi:isi-kode {--dry-run : Hanya hitung, tidak menulis}';

    protected $description = 'Isi kode pendaftaran acak untuk company yang belum punya (idempotent)';

    public function handle(): int
    {
        $query = DB::table('companies')->whereNull('kode_pendaftaran');
        $jumlah = (clone $query)->count();

        if ($this->option('dry-run')) {
            $this->info("{$jumlah} company belum punya kode (dry-run, tidak ada yang ditulis).");
            return self::SUCCESS;
        }

        $terisi = 0;
        $query->orderBy('id')->select('id')->chunkById(200, function ($rows) use (&$terisi) {
            foreach ($rows as $row) {
                for ($coba = 0; $coba < 10; $coba++) {
                    $kode = self::buatKode();
                    if (DB::table('companies')->where('kode_pendaftaran', $kode)->exists()) {
                        continue;
                    }
                    // whereNull menjaga idempotensi bila dua proses berjalan bersamaan.
                    $terisi += DB::table('companies')
                        ->where('id', $row->id)->whereNull('kode_pendaftaran')
                        ->update(['kode_pendaftaran' => $kode]);
                    break;
                }
            }
        });

        $this->info("Selesai: {$terisi} dari {$jumlah} company diberi kode.");
        return self::SUCCESS;
    }

    public static function buatKode(): string
    {
        $alfabet = (string) config('registrasi.kode_alfabet');
        $panjang = (int) config('registrasi.kode_panjang', 10);
        $maks = strlen($alfabet) - 1;
        $kode = '';
        for ($i = 0; $i < $panjang; $i++) {
            $kode .= $alfabet[random_int(0, $maks)];
        }
        return $kode;
    }
}
