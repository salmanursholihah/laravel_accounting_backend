<?php

namespace App\Providers;

use App\Services\Accounting\Posting\JournalRuleRegistry;
use App\Services\Accounting\Posting\PostingHandlerRegistry;
use App\Services\Sales\Deliveries\SalesDeliveryPostingHandler;
use App\Services\Sales\DownPayments\SalesDownPaymentPostingHandler;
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
        $this->loadRoutesFrom(base_path('routes/sales_b6.php'));
        $this->loadRoutesFrom(base_path('routes/sales_b6b.php'));
    }
}
