<?php

namespace App\Console\Commands;

use App\Services\Platform\Integrity\IntegrityRunner;
use Illuminate\Console\Command;

/** Pemeriksaan integritas malam (SA-4). Keluar FAILURE bila ada temuan agar mudah dipantau. */
class PlatformIntegrityCheck extends Command
{
    protected $signature = 'platform:integrity-check';

    protected $description = 'Periksa konsistensi jurnal, saldo ringkas, stok, dan sisa tagihan semua perusahaan aktif';

    public function handle(IntegrityRunner $runner): int
    {
        $run = \Illuminate\Support\Facades\DB::table('platform_integrity_runs')->where('id', $runner->run('malam'))->first();
        $this->line("Diperiksa {$run->perusahaan_diperiksa} perusahaan, temuan {$run->total_temuan}, status {$run->status}.");

        return $run->status === 'ok' ? self::SUCCESS : self::FAILURE;
    }
}
