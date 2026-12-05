<?php

namespace App\Http\Middleware;

use App\Services\SuperAdmin\AccessSecurityService;
use App\Services\SuperAdmin\SessionRevocation;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerbang /platform/*. Alias: platform.admin. Parameter "setup" dipakai rute pengaktifan 2FA (boleh sebelum 2FA aktif).
 * Syarat: login sesi, is_admin_platform, status aktif, sesi tidak dicabut, 2FA aktif DAN sudah diverifikasi pada sesi ini.
 */
class EnsurePlatformAdmin
{
    public function handle(Request $request, Closure $next, string $mode = ''): Response
    {
        $user = Auth::guard('web')->user();
        if (! $user) {
            return redirect()->guest(route('sa.login'));
        }
        if (! $user->is_admin_platform) {
            abort(403, 'Khusus Super Admin Platform.');
        }
        if ($user->status !== 'active' || SessionRevocation::revoked($user, $request->session())) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('sa.login');
        }

        // SA-7: batas idle dan maksimum sesi Super Admin
        if (app(AccessSecurityService::class)->sessionExpired($request->session())) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('sa.login')->withErrors(['email' => 'Sesi berakhir karena batas waktu. Masuk lagi.']);
        }

        $verified = (bool) $request->session()->get('sa_2fa_ok');
        if (! $user->hasTwoFactorEnabled()) {
            return $mode === 'setup' ? $next($request) : redirect()->route('sa.2fa.setup');
        }
        if (! $verified) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();

            return redirect()->route('sa.login');
        }

        return $next($request);
    }
}
