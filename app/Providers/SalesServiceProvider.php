<?php

namespace App\Providers;

use App\Services\Accounting\Posting\JournalRuleRegistry;
use App\Services\Accounting\Posting\PostingHandlerRegistry;
use App\Services\Sales\Invoices\SalesInvoicePostingHandler;
use App\Services\Sales\Receipts\SalesReceiptPostingHandler;
use App\Services\Sales\Returns\SalesReturnPostingHandler;
use Illuminate\Support\ServiceProvider;

/** Modul Penjualan. Mendaftarkan handler dan aturan jurnal ke inti akuntansi; tidak menulis jurnal/stok sendiri. Daftarkan SETELAH Stock. */
class SalesServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $handlers = $this->app->make(PostingHandlerRegistry::class);
        $rules = $this->app->make(JournalRuleRegistry::class);

        foreach ([new SalesInvoicePostingHandler(), new SalesReceiptPostingHandler(), new SalesReturnPostingHandler()] as $handler) {
            $handlers->register($handler);
            $rules->register(...$handler->journalRules());
        }

        $this->loadRoutesFrom(base_path('routes/sales.php'));
    }
}
