<?php

namespace App\Modules\Integration;

use Illuminate\Support\ServiceProvider;

/** B10: Integrasi Midtrans. Daftarkan di config/app.php setelah SalesB9ServiceProvider. */
class IntegrationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(__DIR__ . '/routes.php');
    }
}
