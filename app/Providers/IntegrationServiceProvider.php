<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/** B10: Integrasi Midtrans. Daftarkan di config/app.php setelah SalesB9ServiceProvider. */
class IntegrationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadRoutesFrom(base_path('routes/integration.php'));
    }
}
