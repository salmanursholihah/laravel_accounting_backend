<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Services\SuperAdmin\DashboardMetrics;
use App\Services\SuperAdmin\RoleOverviewService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(DashboardMetrics $metrics, RoleOverviewService $roles): View
    {
        return view('superadmin.dashboard', ['m' => $metrics->summary(), 'kom' => $roles->composition()]);
    }
}
