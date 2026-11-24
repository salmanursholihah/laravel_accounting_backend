<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/** B9: Komisi, Target, SPT PPN, Desain Cetakan (hanya rute; tidak ada handler posting). Daftarkan setelah StockB8ServiceProvider. */
class SalesB9ServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/sales_b9.php'));
    }
}
