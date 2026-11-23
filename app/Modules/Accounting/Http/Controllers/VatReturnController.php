<?php

namespace App\Modules\Accounting\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Reports\VatReturnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VatReturnController extends Controller
{
    public function __invoke(Request $r, VatReturnService $svc): JsonResponse
    {
        $d = $r->validate(['masa' => ['required', 'date_format:Y-m'], 'rinci' => ['sometimes', 'boolean']]);

        return response()->json(['data' => $svc->build($d['masa'], (bool) ($d['rinci'] ?? false))]);
    }
}
