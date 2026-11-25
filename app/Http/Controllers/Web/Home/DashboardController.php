<?php

namespace App\Http\Controllers\Web\Home;

use App\Http\Controllers\Controller;
use App\Support\Web\Navigation;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, Navigation $nav): View
    {
        return view('pages.home.dashboard', [
            'shortcuts' => array_values(array_filter($nav->items($request->user()), fn ($i) => $i['route'] !== 'web.dashboard')),
        ]);
    }
}
