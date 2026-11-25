<?php

namespace App\Http\Controllers\Api\Purchasing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Purchasing\IndexPurchasePaymentRequest;
use App\Http\Requests\Api\Purchasing\OpenInvoicesPurchasePaymentRequest;
use App\Models\PurchasePayment;
use App\Services\Purchasing\Payments\PurchasePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** CRUD Draft Pembayaran Pembelian + daftar faktur terbuka (P4). Posting/Void: POST /documents/purchase_payment/{id}/post|void. */
class PurchasePaymentController extends Controller
{
    public function index(IndexPurchasePaymentRequest $request): JsonResponse
    {
        $limit = (int) $request->input('limit', 50);
        $q = PurchasePayment::query()->orderByDesc('id');
        foreach (['status', 'contact_id'] as $c) {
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

        return response()->json(['data' => $rows->map(fn ($d) => $this->present($d))->values(), 'next_before_id' => $more ? $rows->last()->id : null]);
    }

    public function show(int $id, PurchasePaymentService $s): JsonResponse
    {
        return response()->json(['data' => $this->present($s->find($id), true)]);
    }

    public function store(Request $request, PurchasePaymentService $s): JsonResponse
    {
        return response()->json(['data' => $this->present($s->create($request->validate($s->rules()), $request->user()), true)], 201);
    }

    public function update(Request $request, int $id, PurchasePaymentService $s): JsonResponse
    {
        return response()->json(['data' => $this->present($s->update($id, $request->validate($s->rules()), $request->user()), true)]);
    }

    public function destroy(int $id, PurchasePaymentService $s): JsonResponse
    {
        $s->delete($id);

        return response()->json(null, 204);
    }

    /** Faktur terbuka satu pemasok; dengan nominal, sekaligus saran alokasi otomatis (jatuh tempo terlama dulu). */
    public function openInvoices(OpenInvoicesPurchasePaymentRequest $request, PurchasePaymentService $s): JsonResponse
    {
        $q = $request->validated();

        return response()->json(['data' => $s->openInvoices((int) $q['contact_id'], $q['nominal'] ?? null, isset($q['tanggal']) ? $request->date('tanggal')->toDateString() : null)]);
    }

    private function present(PurchasePayment $d, bool $withAllocations = false): array
    {
        $out = [
            'id' => (int) $d->id, 'public_id' => $d->public_id, 'nomor' => $d->nomor, 'tanggal' => $d->tanggal->toDateString(), 'status' => $d->status,
            'contact_id' => $d->contact_id, 'rekening_id' => $d->rekening_pembayaran_id, 'nominal' => (string) $d->nominal, 'memo' => $d->memo,
            'journal_id' => $d->journal_id, 'version' => (int) $d->version, 'alasan_void' => $d->alasan_void,
        ];

        return $withAllocations ? $out + ['alokasi' => $d->allocations->map(fn ($a) => [
            'purchase_invoice_id' => (int) $a->purchase_invoice_id, 'nominal' => (string) $a->nominal_dialokasikan,
        ])->values()] : $out;
    }
}
