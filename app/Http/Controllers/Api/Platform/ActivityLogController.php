<?php

namespace App\Http\Controllers\Api\Platform;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Platform\IndexActivityLogRequest;
use App\Services\Platform\Audit\ActivityLogService;
use Illuminate\Http\JsonResponse;

class ActivityLogController extends Controller
{
    public function index(IndexActivityLogRequest $request, ActivityLogService $s): JsonResponse
    {
        $f = $request->validated();

        return response()->json($s->search($f));
    }
}
