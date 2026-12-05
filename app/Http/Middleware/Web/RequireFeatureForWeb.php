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

        abort_unless(app(\App\Services\Platform\Plans\FeatureFlags::class)->enabledForCurrent($fitur), 403, 'Fitur ini tidak termasuk paket perusahaan Anda.'); // SA-2

        abort_unless(
            $request->route('id') === null || $this->checker->canOnDocumentId($user, $fitur, $aksi, $request->route('id')),
            403,
            'Anda hanya boleh memproses dokumen buatan sendiri.'
        );

        return $next($request);
    }
}
