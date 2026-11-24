<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Sales\Commission\CommissionService;
use App\Modules\Sales\Models\CommissionRecord;
use App\Modules\Sales\Models\SalesTarget;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommissionController extends Controller
{
    public function __construct(private CommissionService $svc)
    {
    }

    public function calculate(Request $r): JsonResponse
    {
        $d = $r->validate(['dari' => ['required', 'date'], 'sampai' => ['required', 'date', 'after_or_equal:dari']]);

        return response()->json(['data' => $this->svc->calculate($r->date('dari')->toDateString(), $r->date('sampai')->toDateString(), $r->user())]);
    }

    public function index(Request $r): JsonResponse
    {
        $d = $r->validate([
            'dari' => ['required', 'date'], 'sampai' => ['required', 'date', 'after_or_equal:dari'], 'salesperson_id' => ['sometimes', 'integer'],
            'before_id' => ['sometimes', 'integer', 'min:1'], 'limit' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $dari = $r->date('dari')->toDateString();
        $sampai = $r->date('sampai')->toDateString();
        $limit = (int) ($d['limit'] ?? 50);

        $q = CommissionRecord::query()->whereBetween('tanggal', [$dari, $sampai])->orderByDesc('id');
        if (isset($d['salesperson_id'])) {
            $q->where('salesperson_id', $d['salesperson_id']);
        }
        if (isset($d['before_id'])) {
            $q->where('id', '<', $d['before_id']);
        }
        $rows = $q->limit($limit + 1)->get();

        return response()->json(['data' => [
            'ringkasan' => $this->svc->summary($dari, $sampai, $d['salesperson_id'] ?? null),
            'rincian' => $rows->take($limit)->map(fn ($c) => [
                'id' => (int) $c->id, 'sales_invoice_id' => (int) $c->sales_invoice_id, 'salesperson_id' => (int) $c->salesperson_id, 'tanggal' => $c->tanggal->toDateString(),
                'dasar_nominal' => (string) $c->dasar_nominal, 'persen' => (string) $c->persen, 'nominal' => (string) $c->nominal, 'status' => $c->status,
            ])->values(),
            'next_before_id' => $rows->count() > $limit ? $rows->take($limit)->last()->id : null,
        ]]);
    }

    public function achievement(int $id): JsonResponse
    {
        return response()->json(['data' => $this->svc->achievement(SalesTarget::query()->findOrFail($id))]);
    }

    public function setSalesperson(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['salesperson_id' => ['present', 'nullable', 'integer']]);
        $inv = $this->svc->assignSalesperson($id, $d['salesperson_id'], $r->user());

        return response()->json(['data' => ['id' => (int) $inv->id, 'salesperson_id' => $inv->salesperson_id]]);
    }
}
