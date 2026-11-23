<?php

namespace App\Modules\Stock\WorkOrders;

use App\Modules\Accounting\Posting\PostingException;
use App\Modules\Stock\Models\WorkOrder;
use App\Modules\Stock\Models\WorkOrderAddition;
use App\Modules\Stock\Models\WorkOrderCompletion;
use Illuminate\Database\Eloquent\Model;

class WorkOrderAdditionPostingHandler extends MaterialIssuePostingHandler
{
    public function docType(): string
    {
        return WorkOrderAdditionService::DOC;
    }

    public function feature(): string
    {
        return 'penambahan_bahan_baku';
    }

    protected function modelClass(): string
    {
        return WorkOrderAddition::class;
    }

    protected function relationName(): string
    {
        return 'lines';
    }

    protected function assertReady(Model $doc): void
    {
        $wo = WorkOrder::query()->lockForUpdate()->find($doc->work_order_id);
        if (! $wo || $wo->status !== 'posted' || $wo->is_selesai) {
            throw PostingException::rule('Pekerjaan Pesanan harus berstatus Posted dan belum selesai.');
        }
    }

    /** Void ditolak bila Pekerjaan Pesanan sudah diselesaikan (biaya barang jadi sudah dihitung dari bahan ini). */
    public function blockers(Model $doc): array
    {
        return WorkOrderCompletion::query()->where('work_order_id', $doc->work_order_id)->where('status', '!=', 'void')->get(['id', 'nomor'])
            ->map(fn ($c) => ['doc_type' => WorkOrderCompletionService::DOC, 'doc_id' => (int) $c->id, 'nomor' => $c->nomor])->all();
    }
}
