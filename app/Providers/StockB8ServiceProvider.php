<?php

namespace App\Providers;

use App\Services\Accounting\Posting\JournalRuleRegistry;
use App\Services\Accounting\Posting\PostingHandlerRegistry;
use App\Services\Stock\WorkOrders\WorkOrderAdditionPostingHandler;
use App\Services\Stock\WorkOrders\WorkOrderCompletionPostingHandler;
use App\Services\Stock\WorkOrders\WorkOrderPostingHandler;
use Illuminate\Support\ServiceProvider;

/** B8: handler Pekerjaan Pesanan (bahan, penambahan, penyelesaian) dan rute B8 (termasuk Permintaan Barang dan Perintah Pembayaran). Daftarkan setelah HrServiceProvider. */
class StockB8ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $handlers = $this->app->make(PostingHandlerRegistry::class);
        $rules = $this->app->make(JournalRuleRegistry::class);
        foreach ([new WorkOrderPostingHandler(), new WorkOrderAdditionPostingHandler(), new WorkOrderCompletionPostingHandler()] as $handler) {
            $handlers->register($handler);
            $rules->register(...$handler->journalRules());
        }
        $this->loadRoutesFrom(base_path('routes/stock_b8.php'));
    }
}
