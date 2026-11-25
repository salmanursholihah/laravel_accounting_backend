<?php

namespace App\Http\Middleware\Web;

use App\Services\Platform\Tenancy\CurrentCompany;
use App\Support\Web\ActiveMemberships;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Padanan Web dari SetCurrentCompany (API): perusahaan aktif diambil dari sesi ('active_company'),
 * hak dicek ulang dari keanggotaan di setiap request. Tanpa/ tidak sah -> kembali ke layar Pilih Perusahaan.
 * Pasang SETELAH web.auth.
 */
class SetCurrentCompanyFromSession
{
    public function __construct(private CurrentCompany $current, private ActiveMemberships $memberships)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $publicId = $request->session()->get(ActiveMemberships::SESSION_KEY);

        if (! $user || ! $publicId) {
            return redirect()->route('web.company.choose');
        }

        $membership = $this->memberships->find($user, (string) $publicId);
        if (! $membership) {
            $request->session()->forget(ActiveMemberships::SESSION_KEY);

            return redirect()->route('web.company.choose')
                ->withErrors(['company_id' => 'Perusahaan tidak tersedia atau Anda bukan anggotanya. Pilih lagi.']);
        }

        $this->current->set($membership->company, $membership);
        Log::withContext(['company_id' => $membership->company_id, 'user_id' => $user->getKey()]);
        View::share('activeCompany', $membership->company);
        View::share('activeRole', $membership->role?->nama);

        return $next($request);
    }

    public function terminate(): void
    {
        $this->current->clear();
    }
}
