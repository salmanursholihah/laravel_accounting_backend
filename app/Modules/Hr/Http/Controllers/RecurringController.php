<?php

namespace App\Modules\Hr\Http\Controllers;

use App\Modules\Hr\Recurring\RecurringService;

class RecurringController extends BaseHrController
{
    protected function service(): object
    {
        return app(RecurringService::class);
    }

    /** Jalankan sekarang semua jadwal yang sudah jatuh tempo untuk template ini (manual; scheduler harian melakukan hal yang sama). */
    public function run(\Illuminate\Http\Request $request, int $id): \Illuminate\Http\JsonResponse
    {
        $t = \App\Modules\Hr\Models\RecurringTemplate::query()->find($id) ?? throw \App\Modules\Hr\HrException::notFound('Template berulang');

        return response()->json(['data' => $this->service()->runDue($t, \Carbon\Carbon::today())]);
    }
}
