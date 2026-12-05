<?php

namespace App\Console\Commands;

use App\Models\RecurringTemplate;
use App\Services\Hr\Recurring\RecurringService;
use App\Models\Company;
use App\Services\Platform\Tenancy\CurrentCompany;
use Carbon\Carbon;
use Illuminate\Console\Command;

/** Terbitkan draf Transaksi Berulang yang jatuh tempo, per perusahaan. Dijadwalkan harian. Aman diulang (idempoten). */
class RecurringRunCommand extends Command
{
    protected $signature = 'recurring:run {--company= : id perusahaan tertentu (default semua)}';

    protected $description = 'Terbitkan draf Transaksi Berulang yang jatuh tempo';

    public function handle(CurrentCompany $current): int
    {
        $q = Company::query();
        if ($this->option('company')) {
            $q->whereKey((int) $this->option('company'));
        }

        $gagal = 0;
        foreach ($q->orderBy('id')->get() as $company) {
            $hasil = $current->runAs($company, function () {
                $out = [];
                foreach (RecurringTemplate::query()->where('status', 'aktif')->where('run_berikut', '<=', Carbon::today()->toDateString())->orderBy('id')->get() as $t) {
                    $out[$t->nama] = app(RecurringService::class)->runDue($t, Carbon::today());
                }

                return $out;
            });
            app(\App\Services\Accounting\ChartOfAccounts\SystemAccountService::class)->flush();
            app(\App\Services\Platform\Access\PermissionChecker::class)->flush();

            foreach ($hasil as $nama => $runs) {
                foreach ($runs as $r) {
                    if ($r['status'] === 'ok') {
                        $this->line("{$company->nama} / {$nama}: {$r['tanggal']} -> dokumen #{$r['dokumen_id']}");
                    } else {
                        $this->warn("{$company->nama} / {$nama}: {$r['tanggal']} GAGAL: {$r['error']}");
                        $gagal++;
                    }
                }
            }
        }

        return $gagal === 0 ? self::SUCCESS : self::FAILURE;
    }
}
