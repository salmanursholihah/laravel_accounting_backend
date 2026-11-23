<?php

namespace App\Modules\Stock\Http\Controllers;

use App\Modules\Accounting\Support\DraftDocController;
use App\Modules\Accounting\Support\DraftService;
use App\Modules\Stock\Models\WorkOrderCompletion;
use App\Modules\Stock\WorkOrders\WorkOrderCompletionService;
use Illuminate\Database\Eloquent\Model;

class WorkOrderCompletionController extends DraftDocController
{
    public function __construct(private WorkOrderCompletionService $svc)
    {
    }

    protected function service(): DraftService
    {
        return $this->svc;
    }

    protected function model(): string
    {
        return WorkOrderCompletion::class;
    }

    protected function present(Model $d, bool $detail): array
    {
        return [
            'id' => (int) $d->id, 'public_id' => $d->public_id, 'nomor' => $d->nomor, 'tanggal' => $d->tanggal->toDateString(), 'status' => $d->status,
            'work_order_id' => (int) $d->work_order_id, 'warehouse_id' => (int) $d->warehouse_id, 'qty_hasil' => (string) $d->qty_hasil,
            'harga_satuan' => (string) $d->harga_satuan, 'nilai' => (string) $d->nilai, 'memo' => $d->memo, 'journal_id' => $d->journal_id,
            'version' => (int) $d->version, 'alasan_void' => $d->alasan_void,
        ];
    }
}
