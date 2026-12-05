<?php

namespace App\Http\Middleware;

use App\Services\Platform\Branding\PlatformBranding;
use App\Services\Platform\Maintenance\MaintenanceService;
use Closure;
use Illuminate\Http\Request;

/**
 * Menolak (503) semua permintaan tenant saat mode pemeliharaan aktif. /platform dan webhook penyedia dikecualikan.
 * Galat membaca status TIDAK PERNAH menghentikan permintaan (gagal terbuka).
 */
class PlatformMaintenance
{
    public function handle(Request $request, Closure $next)
    {
        try {
            $s = app(MaintenanceService::class)->state();
        } catch (\Throwable) {
            return $next($request);
        }
        if (! $s['aktif'] || $request->is(...config('platform_ops.maintenance_exempt', []))) {
            return $next($request);
        }
        $msg = $s['pesan'] ?: 'Sistem sedang dalam pemeliharaan.';
        $headers = ['Retry-After' => '300'];
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json(['message' => $msg, 'maintenance' => true, 'perkiraan_selesai' => $s['perkiraan_selesai']], 503, $headers);
        }

        try {
            $brand = PlatformBranding::get();
        } catch (\Throwable) {
            $brand = PlatformBranding::DEFAULTS + ['ada_logo' => false, 'logo_url' => null];
        }

        return response()->view('errors.platform-maintenance', ['pesan' => $msg, 'selesai' => $s['perkiraan_selesai'], 'brand' => $brand], 503, $headers);
    }
}
