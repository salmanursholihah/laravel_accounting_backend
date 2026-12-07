<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * "Pintu rahasia" halaman masuk Super Admin. Bila PLATFORM_DOOR_KEY diisi, /platform/masuk dan /platform/verifikasi
 * hanya terbuka setelah mengunjungi tautan khusus  /platform/masuk?k=<kunci>  (sekali per sesi). Selain itu 404,
 * seolah halamannya tidak ada. Bila kunci kosong, perilaku lama (tanpa pintu) tetap berlaku. Lapisan ini TAMBAHAN
 * di atas daftar IP (platform.ip) dan 2FA, bukan pengganti.
 */
class EnsurePlatformDoor
{
    public function handle(Request $request, Closure $next)
    {
        $key = (string) config('services.platform_door_key', '');
        if ($key === '' || $request->session()->get('sa_door') === true) {
            return $next($request);
        }
        $given = (string) $request->query('k', '');
        if ($request->isMethod('GET') && $given !== '' && hash_equals($key, $given)) {
            $request->session()->put('sa_door', true);

            return redirect($request->url());
        }
        abort(404);
    }
}
