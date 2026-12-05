<?php

namespace App\Http\Middleware;

use App\Models\PlatformAuditLog;
use App\Services\SuperAdmin\AccessSecurityService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/** SA-7: alias platform.ip. Menolak (403) IP di luar daftar bila daftar IP aktif. Penolakan dicatat paling banyak sekali per jam per IP. */
class EnsurePlatformIp
{
    public function __construct(private AccessSecurityService $sec)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $ip = (string) $request->ip();
        if ($this->sec->permits($ip)) {
            return $next($request);
        }
        if (Cache::add('sa.ipblock:' . $ip, 1, 3600)) {
            PlatformAuditLog::record(null, 'platform.ip_blocked', 'platform', null, $ip, null, ['path' => '/' . ltrim($request->path(), '/')]);
        }
        abort(403, 'Akses ke area ini dibatasi.');
    }
}
