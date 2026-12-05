<?php

namespace App\Services\Platform\Access;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pemakaian di route: ->middleware(['company', 'feature:faktur_penjualan,create'])
 * Cek per-dokumen (hanya_miliknya) dilakukan di Policy/service dengan PermissionChecker::can(..., $dokumen).
 */
class RequireFeature
{
    public function __construct(private PermissionChecker $checker)
    {
    }

    public function handle(Request $request, Closure $next, string $fitur, string $aksi): Response
    {
        $user = $request->user();

        if (! $user || ! $this->checker->can($user, $fitur, $aksi)) {
            return response()->json([
                'message' => 'Anda tidak punya akses ke fitur ini.',
                'code' => 'forbidden',
                'fitur' => $fitur,
                'aksi' => $aksi,
            ], 403);
        }

        // SA-2: fitur tambahan yang tidak termasuk paket/perusahaan ini
        if (! app(\App\Services\Platform\Plans\FeatureFlags::class)->enabledForCurrent($fitur)) {
            return response()->json(['message' => 'Fitur ini tidak termasuk paket perusahaan Anda.', 'code' => 'feature_not_in_plan', 'fitur' => $fitur], 403);
        }

        // "hanya miliknya" untuk ubah/hapus/dll: dokumen orang lain ditolak (terpusat, berlaku untuk semua rute ber-{id})
        if ($request->route('id') !== null && ! $this->checker->canOnDocumentId($user, $fitur, $aksi, $request->route('id'))) {
            return response()->json([
                'message' => 'Anda hanya boleh memproses dokumen buatan sendiri.',
                'code' => 'forbidden_own_only',
                'fitur' => $fitur,
                'aksi' => $aksi,
            ], 403);
        }

        return $next($request);
    }
}
