<?php

namespace App\Http\Middleware\Web;

use App\Services\Platform\Access\PermissionChecker;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Padanan Web dari RequireFeature (API, JSON): hak ditolak -> halaman 403. Pakai: ->middleware('feature.web:syarat_pembayaran,view'). */
class RequireFeatureForWeb
{
    public function __construct(private PermissionChecker $checker)
    {
    }

    public function handle(Request $request, Closure $next, string $fitur, string $aksi): Response
    {
        $user = $request->user();

        abort_unless($user && $this->checker->can($user, $fitur, $aksi), 403, 'Anda tidak punya akses ke fitur ini.');

        return $next($request);
    }
}
