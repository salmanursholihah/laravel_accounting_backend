<?php

namespace App\Modules\Hr;

use App\Modules\Accounting\Posting\JournalRuleRegistry;
use App\Modules\Accounting\Posting\PostingHandlerRegistry;
use App\Modules\Hr\Payroll\PayrollPostingHandler;
use Illuminate\Support\ServiceProvider;

/** B7: Kontak, Karyawan, Gaji/Tunjangan, Pencatatan Gaji, Transaksi Berulang. Daftarkan di config/app.php setelah SalesB6ServiceProvider. */
class HrServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $handler = new PayrollPostingHandler();
        $this->app->make(PostingHandlerRegistry::class)->register($handler);
        $this->app->make(JournalRuleRegistry::class)->register(...$handler->journalRules());
        $this->loadRoutesFrom(__DIR__ . '/routes.php');
    }
}
