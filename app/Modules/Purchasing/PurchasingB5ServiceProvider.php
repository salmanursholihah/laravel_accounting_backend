<?php

namespace App\Modules\Purchasing;

use App\Modules\Accounting\Posting\JournalRuleRegistry;
use App\Modules\Accounting\Posting\PostingHandlerRegistry;
use App\Modules\Purchasing\DownPayments\PurchaseDownPaymentPostingHandler;
use App\Modules\Purchasing\Receipts\GoodsReceiptPostingHandler;
use Illuminate\Support\ServiceProvider;

/** B5: handler Penerimaan Barang dan Uang Muka Pembelian, plus rutenya (PO tidak diposting lewat orkestrator). Daftarkan setelah PurchasingServiceProvider. */
class PurchasingB5ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $handlers = $this->app->make(PostingHandlerRegistry::class);
        $rules = $this->app->make(JournalRuleRegistry::class);
        foreach ([new GoodsReceiptPostingHandler(), new PurchaseDownPaymentPostingHandler()] as $handler) {
            $handlers->register($handler);
            $rules->register(...$handler->journalRules());
        }
        $this->loadRoutesFrom(__DIR__ . '/routes_b5.php');
    }
}
