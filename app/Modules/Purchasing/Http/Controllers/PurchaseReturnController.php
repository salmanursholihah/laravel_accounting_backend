<?php

namespace App\Modules\Purchasing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Returns\PurchaseReturnService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** CRUD Draft Retur Pembelian. Posting/Void: POST /documents/purchase_return/{id}/post|void (hak dicek orkestrator). */
class PurchaseReturnController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['sometimes', 'in:draft,pending_approval,posted,void'], 'contact_id' => ['sometimes', 'integer'],
            'purchase_invoice_id' => ['sometimes', 'integer'], 'dari' => ['sometimes', 'date'], 'sampai' => ['sometimes', 'date', 'after_or_equal:dari'],
            'q' => ['sometimes', 'string', 'max:50'], 'before_id' => ['sometimes', 'integer', 'min:1'], 'limit' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $limit = (int) $request->input('limit', 50);
        $q = PurchaseReturn::query()->orderByDesc('id');
        foreach (['status', 'contact_id', 'purchase_invoice_id'] as $c) {
            if ($request->filled($c)) {
                $q->where($c, $request->input($c));
            }
        }
        if ($request->filled('dari')) {
            $q->where('tanggal', '>=', $request->date('dari')->toDateString());
        }
        if ($request->filled('sampai')) {
            $q->where('tanggal', '<=', $request->date('sampai')->toDateString());
        }
        if ($request->filled('q')) {
            $q->where('nomor', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $request->input('q')) . '%');
        }
        if ($request->filled('before_id')) {
            $q->where('id', '<', $request->integer('before_id'));
        }
        $rows = $q->limit($limit + 1)->get();
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit);

        return response()->json(['data' => $rows->map(fn ($d) => $this->present($d, false))->values(), 'next_before_id' => $more ? $rows->last()->id : null]);
    }

    public function returnable(int $invoiceId, PurchaseReturnService $svc): JsonResponse
    {
        return response()->json(['data' => $svc->returnable($invoiceId)]);
    }

    public function show(int $id, PurchaseReturnService $svc): JsonResponse
    {
        return response()->json(['data' => $this->present($svc->find($id), true)]);
    }

    public function store(Request $request, PurchaseReturnService $svc): JsonResponse
    {
        return response()->json(['data' => $this->present($svc->create($request->validate($svc->rules()), $request->user()), true)], 201);
    }

    public function update(Request $request, int $id, PurchaseReturnService $svc): JsonResponse
    {
        return response()->json(['data' => $this->present($svc->update($id, $request->validate($svc->rules()), $request->user()), true)]);
    }

    public function destroy(int $id, PurchaseReturnService $svc): JsonResponse
    {
        $svc->delete($id);

        return response()->json(null, 204);
    }

    private function present(PurchaseReturn $d, bool $withLines): array
    {
        $o = [
            'id' => (int) $d->id, 'public_id' => $d->public_id, 'nomor' => $d->nomor, 'tanggal' => $d->tanggal->toDateString(), 'status' => $d->status,
            'contact_id' => (int) $d->contact_id, 'purchase_invoice_id' => (int) $d->purchase_invoice_id, 'alasan' => $d->alasan, 'subtotal' => (string) $d->subtotal, 'diskon' => (string) $d->diskon, 'dpp' => (string) $d->dpp,
            'total_pajak' => (string) $d->total_pajak, 'total' => (string) $d->total, 'memo' => $d->memo, 'journal_id' => $d->journal_id,
            'version' => (int) $d->version, 'alasan_void' => $d->alasan_void,
        ];
        if (! $withLines) {
            return $o;
        }

        return $o + ['lines' => $d->lines->map(fn ($l) => [
            'line_no' => (int) $l->line_no, 'source_line_id' => $l->source_line_id, 'item_id' => $l->item_id, 'account_id' => $l->account_id,
            'deskripsi' => $l->deskripsi, 'qty' => (string) $l->qty, 'unit_id' => $l->unit_id, 'harga' => (string) $l->harga,
            'diskon_persen' => (string) $l->diskon_persen, 'tax_code_id' => $l->tax_code_id, 'jumlah' => (string) $l->jumlah, 'warehouse_id' => $l->warehouse_id,
        ])->values()];
    }
}
