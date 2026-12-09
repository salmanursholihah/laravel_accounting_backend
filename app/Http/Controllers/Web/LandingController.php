<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Platform\Landing\LandingContent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Halaman depan "/". Tamu melihat landing (isinya diatur Super Admin di /platform/halaman-depan);
 * yang sudah login diarahkan sesuai jenis akunnya. Super Admin boleh melihat dengan ?pratinjau=1.
 */
class LandingController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $u = Auth::guard('web')->user();
        $pratinjau = $u && $u->is_admin_platform && $request->boolean('pratinjau');
        if ($u && ! $pratinjau) {
            return redirect()->route($u->is_admin_platform ? 'sa.dashboard' : 'web.dashboard');
        }

        $c = LandingContent::all();
        $urutan = collect(LandingContent::ORDERABLE)
            ->filter(fn ($k) => $c[$k]['aktif'])
            ->sortBy(fn ($k) => $c[$k]['urutan'])
            ->values()->all();

        return view('landing', [
            'c' => $c,
            'urutan' => $urutan,
            'plans' => in_array('harga', $urutan, true) ? LandingContent::plans() : [],
            'open' => (bool) $c['umum']['isi']['buka_pendaftaran'],
            'pratinjau' => $pratinjau,
        ]);
    }
}
