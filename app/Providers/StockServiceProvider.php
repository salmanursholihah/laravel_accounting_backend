<?php

namespace App\Providers;

use App\Services\Accounting\Ledger\OpeningStockPort;
use App\Services\Accounting\Posting\JournalRuleRegistry;
use App\Services\Accounting\Posting\PostingHandlerRegistry;
use App\Services\Accounting\Posting\StockMovementApplier;
use App\Services\Stock\Adjustments\StockAdjustmentPostingHandler;
use App\Services\Stock\Ledger\StockLedgerService;
use App\Services\Stock\OpeningStock\OpeningStockService;
use Illuminate\Support\ServiceProvider;

/**
 * Modul inti stok. Mengganti binding NoStockMovement (AccountingServiceProvider) dengan StockLedgerService dan
 * mendaftarkan handler + aturan jurnal Penyesuaian Persediaan. Provider ini harus terdaftar SETELAH AccountingServiceProvider.
 */
class StockServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(StockMovementApplier::class, StockLedgerService::class);
        $this->app->bind(OpeningStockPort::class, OpeningStockService::class);
    }

    public function boot(): void
    {
        $handler = new StockAdjustmentPostingHandler();
        $this->app->make(PostingHandlerRegistry::class)->register($handler);
        $this->app->make(JournalRuleRegistry::class)->register(...$handler->journalRules());

        $this->loadRoutesFrom(base_path('routes/stock.php'));
    }
}
