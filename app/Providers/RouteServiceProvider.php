<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to your application's "home" route.
     *
     * Typically, users are redirected here after authentication.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, and other route configuration.
     */
    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip());
        });

        // Registrasi (Jalur B/C): batas per IP per menit & per jam (cegah brute force kode perusahaan / spam akun).
        RateLimiter::for('registrasi-bergabung', function (Request $request) {
            return [
                Limit::perMinute((int) config('registrasi.throttle.bergabung_per_menit', 5))->by('rb-m|' . $request->ip()),
                Limit::perHour((int) config('registrasi.throttle.kode_per_jam', 20))->by('rb-h|' . $request->ip()),
            ];
        });
        RateLimiter::for('verifikasi-ulang', function (Request $request) {
            return [
                Limit::perHour((int) config('registrasi.throttle.verifikasi_ulang_per_jam', 3))->by('vu|' . strtolower((string) $request->input('email')) . '|' . $request->ip()),
                Limit::perHour(20)->by('vu-ip|' . $request->ip()),
            ];
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        $this->routes(function () {
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api/index.php'));

            Route::middleware('web')
                ->group(base_path('routes/web/index.php'));

            // Super Admin Platform (/platform/*), terpisah dari /panel
            Route::middleware('web')
                ->group(base_path('routes/web/superadmin.php'));
        });
    }
}
