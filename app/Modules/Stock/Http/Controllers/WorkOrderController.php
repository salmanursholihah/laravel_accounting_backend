<?php

namespace App\Modules\Stock\Http\Controllers;

use App\Modules\Accounting\Support\DraftDocController;
use App\Modules\Accounting\Support\DraftService;
use App\Modules\Accounting\Support\Money;
use App\Modules\Stock\Models\WorkOrder;
use App\Modules\Stock\Models\WorkOrderAddition;
use App\Modules\Stock\Models\WorkOrderAdditionLine;
use App\Modules\Stock\Models\WorkOrderMaterial;
use App\Modules\Stock\WorkOrders\WorkOrderService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;

class WorkOrderController extends DraftDocController
{
    public function __construct(private WorkOrderService $svc)
    {
    }

    protected function service(): DraftService
    {
        return $this->svc;
    }

    protected function model(): string
    {
        return WorkOrder::class;
    }

    /** Biaya bahan yang sudah masuk Barang Dalam Proses (bahan awal + penambahan Posted). */
    public function cost(int $id): JsonResponse
    {
        $wo = WorkOrder::query()->findOrFail($id);
        $awal = Money::round(Money::sum(WorkOrderMaterial::query()->where('work_order_id', $wo->getKey())->pluck('nilai')->map(fn ($v) => (string) $v)));
        $ids = WorkOrderAddition::query()->where('work_order_id', $wo->getKey())->where('status', 'posted')->pluck('id');
        $tambah = Money::round(Money::sum(WorkOrderAdditionLine::query()->whereIn('work_order_addition_id', $ids)->pluck('nilai')->map(fn ($v) => (string) $v)));

        return response()->json(['data' => ['bahan_awal' => $awal, 'bahan_tambahan' => $tambah, 'total_bdp' => Money::round(Money::add($awal, $tambah))]]);
    }

    protected function present(Model $d, bool $detail): array
    {
        $o = [
            'id' => (int) $d->id, 'public_id' => $d->public_id, 'nomor' => $d->nomor, 'tanggal' => $d->tanggal->toDateString(), 'status' => $d->status,
            'item_hasil_id' => (int) $d->item_hasil_id, 'warehouse_hasil_id' => (int) $d->warehouse_hasil_id, 'qty_rencana' => (string) $d->qty_rencana,
            'is_selesai' => (bool) $d->is_selesai, 'tanggal_selesai' => $d->tanggal_selesai?->toDateString(), 'memo' => $d->memo,
            'journal_id' => $d->journal_id, 'version' => (int) $d->version, 'alasan_void' => $d->alasan_void,
        ];

        return $detail ? $o + ['materials' => $d->materials->map(fn ($l) => [
            'line_no' => (int) $l->line_no, 'item_id' => (int) $l->item_id, 'warehouse_id' => (int) $l->warehouse_id, 'deskripsi' => $l->deskripsi, 'qty' => (string) $l->qty, 'nilai' => (string) $l->nilai,
        ])->values()] : $o;
    }
}
