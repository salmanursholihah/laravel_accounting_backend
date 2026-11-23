<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Modules\Accounting\Support\DraftDocController;
use App\Modules\Accounting\Support\DraftService;
use App\Modules\Purchasing\Models\PaymentOrder;
use App\Modules\Purchasing\PaymentOrders\PaymentOrderService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentOrderController extends DraftDocController
{
    public function __construct(private PaymentOrderService $svc)
    {
    }

    protected function service(): DraftService
    {
        return $this->svc;
    }

    protected function model(): string
    {
        return PaymentOrder::class;
    }

    public function open(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => $this->present($this->svc->open($id, $r->user()), true)]);
    }

    public function cancel(Request $r, int $id): JsonResponse
    {
        $v = $r->validate(['alasan' => ['required', 'string', 'max:500']]);

        return response()->json(['data' => $this->present($this->svc->cancel($id, $v['alasan'], $r->user()), true)]);
    }

    public function execute(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => $this->present($this->svc->execute($id, $r->user()), true)]);
    }

    protected function present(Model $d, bool $detail): array
    {
        $o = [
            'id' => (int) $d->id, 'public_id' => $d->public_id, 'nomor' => $d->nomor, 'tanggal_rencana' => $d->tanggal_rencana->toDateString(),
            'status' => $d->status, 'rekening_id' => $d->rekening_id, 'memo' => $d->memo, 'alasan_batal' => $d->alasan_batal, 'version' => (int) $d->version,
            'dieksekusi_pada' => $d->dieksekusi_pada?->toIso8601String(),
        ];

        return $detail ? $o + ['lines' => $d->lines->map(fn ($l) => [
            'line_no' => (int) $l->line_no, 'purchase_invoice_id' => (int) $l->purchase_invoice_id, 'contact_id' => (int) $l->contact_id,
            'nominal' => (string) $l->nominal, 'purchase_payment_id' => $l->purchase_payment_id,
        ])->values()] : $o;
    }
}
