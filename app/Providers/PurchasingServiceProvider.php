<?php

namespace App\Providers;

use App\Services\Accounting\Posting\JournalRuleRegistry;
use App\Services\Accounting\Posting\PostingHandlerRegistry;
use App\Services\Purchasing\Invoices\PurchaseInvoicePostingHandler;
use App\Services\Purchasing\Payments\PurchasePaymentPostingHandler;
use App\Services\Purchasing\Returns\PurchaseReturnPostingHandler;
use Illuminate\Support\ServiceProvider;

/** Modul Pembelian. Mendaftarkan handler dan aturan jurnal ke inti akuntansi; tidak menulis jurnal/stok sendiri. Daftarkan SETELAH Stock. */
class PurchasingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $handlers = $this->app->make(PostingHandlerRegistry::class);
        $rules = $this->app->make(JournalRuleRegistry::class);

        foreach ([new PurchaseInvoicePostingHandler(), new PurchasePaymentPostingHandler(), new PurchaseReturnPostingHandler()] as $handler) {
            $handlers->register($handler);
            $rules->register(...$handler->journalRules());
        }

        $this->loadRoutesFrom(base_path('routes/purchasing.php'));
    }
}
