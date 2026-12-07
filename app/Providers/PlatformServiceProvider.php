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
        $this->app->scoped(\App\Services\Platform\Templates\RbacTemplate::class); // SA-8
    }

    public function boot(): void
    {
        $router = $this->app['router'];
        $router->aliasMiddleware('company', SetCurrentCompany::class);
        $router->aliasMiddleware('feature', RequireFeature::class);
        $router->aliasMiddleware('web.auth', \App\Http\Middleware\Web\EnsureWebAuthenticated::class);
        $router->aliasMiddleware('company.web', \App\Http\Middleware\Web\SetCurrentCompanyFromSession::class);
        $router->aliasMiddleware('feature.web', \App\Http\Middleware\Web\RequireFeatureForWeb::class);
        $router->aliasMiddleware('platform.admin', \App\Http\Middleware\EnsurePlatformAdmin::class);
        $router->aliasMiddleware('platform.ip', \App\Http\Middleware\EnsurePlatformIp::class);
        $router->aliasMiddleware('platform.door', \App\Http\Middleware\EnsurePlatformDoor::class); // SA-7

        // SA-1: catat waktu login sesi + riwayat login
        \Illuminate\Support\Facades\Event::listen(\App\Services\Platform\Events\CompanyCreated::class, \App\Listeners\AssignDefaultPlanForCompany::class); // SA-2
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Login::class, \App\Listeners\RecordWebLogin::class);

        // SA-3: SMTP pengirim platform (bila diaktifkan Super Admin). Galat DB (mis. saat migrasi pertama) tidak boleh menghentikan boot.
        try {
            $this->app->make(\App\Services\Platform\Integrations\PlatformIntegrations::class)->applyMail();
        } catch (\Throwable) {
        }

        // "hanya miliknya" ditegakkan pada query semua model dokumen (daftar, lihat, ubah, hapus, posting)
        \App\Services\Platform\Access\OwnDocumentRegistry::register();
    }
}
