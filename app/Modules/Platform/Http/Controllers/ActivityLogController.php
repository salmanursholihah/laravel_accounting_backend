<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Audit\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ActivityLogController extends Controller
{
    public function index(Request $request, ActivityLogService $s): JsonResponse
    {
        $f = $request->validate([
            'user_id' => ['sometimes', 'integer'],
            'entity_type' => ['sometimes', 'string', 'max:60'],
            'entity_id' => ['sometimes', 'integer'],
            'aksi' => ['sometimes', 'string', 'max:40'],
            'dari' => ['sometimes', 'date'],
            'sampai' => ['sometimes', 'date', 'after_or_equal:dari'],
            'before_id' => ['sometimes', 'integer'],
            'limit' => ['sometimes', 'integer', 'between:10,100'],
        ]);

        return response()->json($s->search($f));
    }
}
