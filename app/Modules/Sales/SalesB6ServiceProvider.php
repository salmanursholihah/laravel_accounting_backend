<?php

namespace App\Modules\Sales;

use App\Modules\Accounting\Posting\JournalRuleRegistry;
use App\Modules\Accounting\Posting\PostingHandlerRegistry;
use App\Modules\Sales\Deliveries\SalesDeliveryPostingHandler;
use App\Modules\Sales\DownPayments\SalesDownPaymentPostingHandler;
use Illuminate\Support\ServiceProvider;

/** B6: handler Pengiriman Pesanan dan Uang Muka Penjualan, plus rute Penawaran/Pesanan/Pengiriman/Uang Muka. Daftarkan setelah SalesServiceProvider. */
class SalesB6ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $handlers = $this->app->make(PostingHandlerRegistry::class);
        $rules = $this->app->make(JournalRuleRegistry::class);
        foreach ([new SalesDeliveryPostingHandler(), new SalesDownPaymentPostingHandler()] as $handler) {
            $handlers->register($handler);
            $rules->register(...$handler->journalRules());
        }
        $this->loadRoutesFrom(__DIR__ . '/routes_b6.php');
        $this->loadRoutesFrom(__DIR__ . '/routes_b6b.php');
    }
}
