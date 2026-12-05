<?php

namespace App\Http\Middleware\Web;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerbang login halaman Web (sesi). Sengaja BUKAN middleware 'auth' bawaan: Authenticate::redirectTo
 * memakai route('login') dan dipakai API; mengubahnya akan mengubah perilaku API.
 */
class EnsureWebAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if ($user && ($user->status !== 'active' || $user->is_admin_platform || \App\Services\SuperAdmin\SessionRevocation::revoked($user, $request->session()))) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $user = null;
        }

        if (! $user) {
            return redirect()->guest(route('web.login'));
        }

        return $next($request);
    }
}
