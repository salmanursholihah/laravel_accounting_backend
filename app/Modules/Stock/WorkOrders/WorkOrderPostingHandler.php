<?php

namespace App\Modules\Stock\WorkOrders;

use App\Modules\Stock\Models\WorkOrder;
use App\Modules\Stock\Models\WorkOrderAddition;
use App\Modules\Stock\Models\WorkOrderCompletion;
use Illuminate\Database\Eloquent\Model;

class WorkOrderPostingHandler extends MaterialIssuePostingHandler
{
    public function docType(): string
    {
        return WorkOrderService::DOC;
    }

    public function feature(): string
    {
        return 'pekerjaan_pesanan';
    }

    protected function modelClass(): string
    {
        return WorkOrder::class;
    }

    protected function relationName(): string
    {
        return 'materials';
    }

    /** Void ditolak selama ada Penambahan Bahan atau Penyelesaian aktif. */
    public function blockers(Model $doc): array
    {
        $out = [];
        foreach (WorkOrderAddition::query()->where('work_order_id', $doc->getKey())->where('status', '!=', 'void')->get(['id', 'nomor']) as $a) {
            $out[] = ['doc_type' => WorkOrderAdditionService::DOC, 'doc_id' => (int) $a->id, 'nomor' => $a->nomor];
        }
        foreach (WorkOrderCompletion::query()->where('work_order_id', $doc->getKey())->where('status', '!=', 'void')->get(['id', 'nomor']) as $c) {
            $out[] = ['doc_type' => WorkOrderCompletionService::DOC, 'doc_id' => (int) $c->id, 'nomor' => $c->nomor];
        }

        return $out;
    }
}
