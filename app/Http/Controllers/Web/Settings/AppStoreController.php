<?php

namespace App\Http\Controllers\Web\Settings;

use App\Http\Controllers\Controller;
use App\Services\Integration\AppCatalogService;
use App\Services\Platform\Access\PermissionChecker;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Toko Aplikasi: katalog layanan tambahan. Kartu hanya tampil untuk layanan yang boleh dilihat pengguna. */
class AppStoreController extends Controller
{
    public function index(Request $request, AppCatalogService $catalog, PermissionChecker $checker): View
    {
        $user = $request->user();
        $items = collect($catalog->items())->filter(fn (array $i) => $checker->can($user, $i['fitur'], 'view'))->groupBy('grup');

        return view('pages.settings.app-store', ['groups' => $items]);
    }
}
