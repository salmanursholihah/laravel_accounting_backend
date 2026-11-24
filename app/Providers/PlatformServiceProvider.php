<?php

namespace App\Providers;

use App\Services\Platform\Access\PermissionChecker;
use App\Services\Platform\Access\RequireFeature;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Platform\Tenancy\SetCurrentCompany;
use Illuminate\Support\ServiceProvider;

class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // scoped = di-reset per request / per job (aman untuk Octane dan queue worker)
        $this->app->scoped(CurrentCompany::class);
        $this->app->scoped(PermissionChecker::class);
    }

    public function boot(): void
    {
        $router = $this->app['router'];
        $router->aliasMiddleware('company', SetCurrentCompany::class);
        $router->aliasMiddleware('feature', RequireFeature::class);

        $this->loadRoutesFrom(base_path('routes/platform.php'));
        $this->loadRoutesFrom(base_path('routes/platform_access.php'));
    }
}
