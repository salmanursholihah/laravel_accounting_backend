<?php

namespace App\Http\Middleware\Web;

use App\Services\SuperAdmin\LoginGate;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Registrasi: dicek di SETIAP request route tenant (setelah web.auth), bukan hanya saat login.
 * User yang hanya punya keanggotaan menunggu/ditolak (atau email Jalur B belum terverifikasi) dikeluarkan.
 * Keanggotaan menunggu juga berstatus 'inactive', sehingga company.web sudah menolaknya; ini lapisan kedua.
 */
class EnsureRegistrationApproved
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if ($user && ($pesan = LoginGate::registrationBlockMessage($user))) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('web.login')->withErrors(['email' => $pesan]);
        }

        return $next($request);
    }
}
