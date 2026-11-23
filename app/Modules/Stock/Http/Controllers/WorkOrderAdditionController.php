<?php

namespace App\Modules\Stock\Http\Controllers;

use App\Modules\Accounting\Support\DraftDocController;
use App\Modules\Accounting\Support\DraftService;
use App\Modules\Stock\Models\WorkOrderAddition;
use App\Modules\Stock\WorkOrders\WorkOrderAdditionService;
use Illuminate\Database\Eloquent\Model;

class WorkOrderAdditionController extends DraftDocController
{
    public function __construct(private WorkOrderAdditionService $svc)
    {
    }

    protected function service(): DraftService
    {
        return $this->svc;
    }

    protected function model(): string
    {
        return WorkOrderAddition::class;
    }

    protected function present(Model $d, bool $detail): array
    {
        $o = [
            'id' => (int) $d->id, 'public_id' => $d->public_id, 'nomor' => $d->nomor, 'tanggal' => $d->tanggal->toDateString(), 'status' => $d->status,
            'work_order_id' => (int) $d->work_order_id, 'memo' => $d->memo, 'journal_id' => $d->journal_id, 'version' => (int) $d->version, 'alasan_void' => $d->alasan_void,
        ];

        return $detail ? $o + ['lines' => $d->lines->map(fn ($l) => [
            'line_no' => (int) $l->line_no, 'item_id' => (int) $l->item_id, 'warehouse_id' => (int) $l->warehouse_id, 'deskripsi' => $l->deskripsi, 'qty' => (string) $l->qty, 'nilai' => (string) $l->nilai,
        ])->values()] : $o;
    }
}
