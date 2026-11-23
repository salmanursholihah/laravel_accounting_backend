<?php

namespace App\Modules\Stock\Http\Controllers;

use App\Modules\Accounting\Support\DraftDocController;
use App\Modules\Accounting\Support\DraftService;
use App\Modules\Stock\ItemRequests\ItemRequestService;
use App\Modules\Stock\Models\ItemRequest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ItemRequestController extends DraftDocController
{
    public function __construct(private ItemRequestService $svc)
    {
    }

    protected function service(): DraftService
    {
        return $this->svc;
    }

    protected function model(): string
    {
        return ItemRequest::class;
    }

    public function open(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => $this->present($this->svc->open($id, $r->user()), true)]);
    }

    public function close(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => $this->present($this->svc->close($id, $r->user()), true)]);
    }

    public function cancel(Request $r, int $id): JsonResponse
    {
        $v = $r->validate(['alasan' => ['required', 'string', 'max:500']]);

        return response()->json(['data' => $this->present($this->svc->cancel($id, $v['alasan'], $r->user()), true)]);
    }

    protected function present(Model $d, bool $detail): array
    {
        $o = [
            'id' => (int) $d->id, 'public_id' => $d->public_id, 'nomor' => $d->nomor, 'tanggal' => $d->tanggal->toDateString(),
            'kebutuhan_tanggal' => $d->kebutuhan_tanggal?->toDateString(), 'status' => $d->status, 'warehouse_id' => $d->warehouse_id,
            'pemohon_id' => $d->pemohon_id, 'keterangan' => $d->keterangan, 'alasan_batal' => $d->alasan_batal, 'version' => (int) $d->version,
        ];

        return $detail ? $o + ['lines' => $d->lines->map(fn ($l) => [
            'line_no' => (int) $l->line_no, 'item_id' => (int) $l->item_id, 'deskripsi' => $l->deskripsi, 'qty' => (string) $l->qty, 'qty_dipenuhi' => (string) $l->qty_dipenuhi,
        ])->values()] : $o;
    }
}
