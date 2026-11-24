<?php

namespace App\Providers;

use App\Services\Accounting\Posting\JournalRuleRegistry;
use App\Services\Accounting\Posting\PostingHandlerRegistry;
use App\Services\Stock\Opname\OpnameResultPostingHandler;
use App\Services\Stock\Transfers\StockTransferPostingHandler;
use Illuminate\Support\ServiceProvider;

/** B4: handler + aturan jurnal Pemindahan Barang dan Hasil Stok Opname, serta rutenya. Daftarkan setelah StockServiceProvider. */
class StockB4ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach ([new StockTransferPostingHandler(), new OpnameResultPostingHandler()] as $handler) {
            $this->app->make(PostingHandlerRegistry::class)->register($handler);
            $this->app->make(JournalRuleRegistry::class)->register(...$handler->journalRules());
        }

        $this->loadRoutesFrom(base_path('routes/stock_b4.php'));
    }
}
