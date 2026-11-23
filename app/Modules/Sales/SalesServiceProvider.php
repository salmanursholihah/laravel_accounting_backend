<?php

namespace App\Modules\Sales;

use App\Modules\Accounting\Posting\JournalRuleRegistry;
use App\Modules\Accounting\Posting\PostingHandlerRegistry;
use App\Modules\Sales\Invoices\SalesInvoicePostingHandler;
use App\Modules\Sales\Receipts\SalesReceiptPostingHandler;
use App\Modules\Sales\Returns\SalesReturnPostingHandler;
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

        $this->loadRoutesFrom(__DIR__ . '/routes.php');
    }
}
