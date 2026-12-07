<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Halaman depan "/". Tamu melihat landing; yang sudah login langsung diarahkan sesuai jenis akunnya. */
class LandingController extends Controller
{
    public function __invoke(): View|RedirectResponse
    {
        $u = Auth::guard('web')->user();
        if ($u) {
            return redirect()->route($u->is_admin_platform ? 'sa.dashboard' : 'web.dashboard');
        }

        return view('landing');
    }
}
