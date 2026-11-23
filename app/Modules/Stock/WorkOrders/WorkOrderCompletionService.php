<?php

namespace App\Modules\Stock\WorkOrders;

use App\Models\User;
use App\Modules\Accounting\Periods\PeriodService;
use App\Modules\Accounting\Support\DraftService;
use App\Modules\Stock\Models\WorkOrder;
use App\Modules\Stock\Models\WorkOrderCompletion;
use App\Modules\Stock\StockException;
use App\Modules\Stock\Support\ChecksStockLines;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/** Penyelesaian Pekerjaan Pesanan: barang jadi masuk stok (Dr Persediaan Barang Jadi, Cr Barang Dalam Proses). Satu penyelesaian per pekerjaan. */
class WorkOrderCompletionService extends DraftService
{
    use ChecksStockLines;

    public const DOC = 'work_order_completion';

    public function rules(): array
    {
        return [
            'work_order_id' => ['required', 'integer'],
            'tanggal' => ['required', 'date'],
            'warehouse_id' => ['nullable', 'integer'],
            'qty_hasil' => ['required', 'regex:/^\d{1,14}(\.\d{1,4})?$/'],
            'memo' => ['nullable', 'string', 'max:500'],
            'version' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function docType(): string
    {
        return self::DOC;
    }

    protected function model(): string
    {
        return WorkOrderCompletion::class;
    }

    protected function usesApproval(): bool
    {
        return true;
    }

    protected function prepare(array $d, User $user, ?Model $existing): array
    {
        $tanggal = Carbon::parse($d['tanggal'])->toDateString();
        app(PeriodService::class)->assertPostable($tanggal);

        $wo = WorkOrder::query()->find((int) $d['work_order_id']);
        if (! $wo || $wo->status !== 'posted' || $wo->is_selesai) {
            throw StockException::invalid('Pekerjaan Pesanan harus sudah diposting dan belum selesai.', 'wo_not_running');
        }
        if ($tanggal < $wo->tanggal->toDateString()) {
            throw StockException::invalid('Tanggal penyelesaian tidak boleh sebelum tanggal Pekerjaan Pesanan.', 'before_wo');
        }
        $dup = WorkOrderCompletion::query()->where('work_order_id', $wo->getKey())->where('status', '!=', 'void')
            ->when($existing, fn ($q) => $q->where('id', '!=', $existing->getKey()))->exists();
        if ($dup) {
            throw StockException::invalid('Pekerjaan Pesanan ini sudah punya dokumen Penyelesaian aktif.', 'dup_completion');
        }
        $wh = $this->activeWarehouse((int) ($d['warehouse_id'] ?? $wo->warehouse_hasil_id), 'Gudang hasil');

        return [[
            'work_order_id' => (int) $wo->getKey(), 'tanggal' => $tanggal, 'warehouse_id' => (int) $wh->getKey(),
            'qty_hasil' => $this->positiveQty($d['qty_hasil'], 'Qty hasil'), 'memo' => $d['memo'] ?? null,
        ], []];
    }
}
