<?php

namespace App\Providers;

use App\Services\Accounting\ChartOfAccounts\SystemAccountService;
use App\Listeners\ApplyChartTemplateForCompany;
use App\Listeners\DeactivatePpnForNonPkp;
use App\Listeners\SeedApprovalRulesForCompany;
use App\Listeners\SeedTaxAndTermsForCompany;
use App\Listeners\SetupAccountingForCompany;
use App\Services\Accounting\Posting\JournalRuleRegistry;
use App\Services\Accounting\Posting\NoStockMovement;
use App\Services\Accounting\Posting\PostingHandlerRegistry;
use App\Services\Accounting\Posting\StockMovementApplier;
use App\Services\Platform\Events\CompanyCreated;
use App\Services\Platform\Events\TaxModeChanged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class AccountingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // cache pemetaan akun sistem per request/job
        $this->app->scoped(SystemAccountService::class);

        // Registri posting: modul bisnis mendaftarkan handler dan aturan jurnal di boot() mereka
        $this->app->singleton(PostingHandlerRegistry::class);
        $this->app->singleton(JournalRuleRegistry::class);
        // Port stok: modul persediaan (Langkah 4) menggantinya dengan implementasi nyata
        $this->app->bindIf(StockMovementApplier::class, NoStockMovement::class);
        $this->app->bindIf(\App\Services\Accounting\Ledger\OpeningStockPort::class, \App\Services\Accounting\Ledger\NullOpeningStock::class);
    }

    public function boot(): void
    {
        // Urutan penting: tahun buku dan penomoran dulu, lalu bagan akun
        Event::listen(CompanyCreated::class, SetupAccountingForCompany::class);
        Event::listen(CompanyCreated::class, ApplyChartTemplateForCompany::class);
        Event::listen(CompanyCreated::class, SeedTaxAndTermsForCompany::class); // setelah bagan akun: butuh akun PPN
        Event::listen(CompanyCreated::class, SeedApprovalRulesForCompany::class); // 6A.5: aturan approval bawaan

        Event::listen(TaxModeChanged::class, DeactivatePpnForNonPkp::class);

        $this->loadRoutesFrom(base_path('routes/accounting.php'));
    }
}
