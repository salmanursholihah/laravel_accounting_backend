<?php

namespace App\Services\Platform\Integrity;

use Illuminate\Support\Facades\DB;

/** Menjalankan IntegrityChecker untuk semua perusahaan aktif dan menyimpan hasil. Satu run berjalan pada satu waktu. */
class IntegrityRunner
{
    public function __construct(private IntegrityChecker $checker)
    {
    }

    /** @return int id run */
    public function run(string $pemicu = 'malam', ?int $by = null): int
    {
        $id = DB::table('platform_integrity_runs')->insertGetId(['pemicu' => $pemicu, 'status' => 'berjalan', 'dijalankan_oleh' => $by, 'mulai' => now()]);
        $total = 0;
        $gagal = false;
        $n = 0;
        foreach (DB::table('companies')->where('status', 'active')->orderBy('id')->pluck('id') as $cid) {
            $n++;
            foreach ($this->checker->checkCompany((int) $cid) as $cek => $jumlah) {
                if ($jumlah === null) {
                    $gagal = true;
                }
                if ($jumlah === null || $jumlah > 0) {
                    DB::table('platform_integrity_findings')->insert(['run_id' => $id, 'company_id' => $cid, 'cek' => $cek, 'jumlah' => $jumlah]);
                    $total += (int) $jumlah;
                }
            }
        }
        DB::table('platform_integrity_runs')->where('id', $id)->update([
            'status' => $total > 0 ? 'temuan' : ($gagal ? 'gagal' : 'ok'), 'perusahaan_diperiksa' => $n, 'total_temuan' => $total, 'selesai' => now(),
        ]);

        return $id;
    }

    public function latest(): ?object
    {
        return DB::table('platform_integrity_runs')->where('status', '<>', 'berjalan')->orderByDesc('id')->first();
    }
}
