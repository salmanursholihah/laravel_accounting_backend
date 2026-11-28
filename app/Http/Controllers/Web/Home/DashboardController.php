<?php

namespace App\Http\Controllers\Web\Home;

use App\Http\Controllers\Controller;
use App\Services\Home\DashboardService;
use App\Support\Web\Navigation;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, Navigation $nav, DashboardService $dash): View
    {
        $user = $request->user();
        $boleh = $dash->rolesFor($user);
        $role = $request->query('role');
        $role = in_array($role, $boleh, true) ? $role : $dash->defaultRole($boleh, view()->shared('activeRole'));

        return view('pages.home.dashboard', [
            'shortcuts' => array_values(array_filter($nav->items($user), fn ($i) => $i['route'] !== 'web.dashboard')),
            'tabs' => $boleh,
            'data' => $role ? $dash->build($user, $role) : null,
        ]);
    }
}
