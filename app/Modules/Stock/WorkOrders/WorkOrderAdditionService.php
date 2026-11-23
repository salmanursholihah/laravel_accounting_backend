<?php

namespace App\Modules\Stock\WorkOrders;

use App\Models\User;
use App\Modules\Accounting\Periods\PeriodService;
use App\Modules\Accounting\Support\DraftService;
use App\Modules\Stock\Models\WorkOrder;
use App\Modules\Stock\Models\WorkOrderAddition;
use App\Modules\Stock\Models\WorkOrderAdditionLine;
use App\Modules\Stock\StockException;
use App\Modules\Stock\Support\ChecksStockLines;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/** Penambahan Bahan Baku: bahan tambahan keluar untuk Pekerjaan Pesanan yang sedang berjalan (jurnal sama dengan bahan awal). */
class WorkOrderAdditionService extends DraftService
{
    use ChecksStockLines;

    public const DOC = 'work_order_addition';

    public function rules(): array
    {
        return [
            'work_order_id' => ['required', 'integer'],
            'tanggal' => ['required', 'date'],
            'memo' => ['nullable', 'string', 'max:500'],
            'version' => ['sometimes', 'integer', 'min:1'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.warehouse_id' => ['required', 'integer'],
            'lines.*.qty' => ['required', 'regex:/^\d{1,14}(\.\d{1,4})?$/'],
            'lines.*.deskripsi' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function docType(): string
    {
        return self::DOC;
    }

    protected function model(): string
    {
        return WorkOrderAddition::class;
    }

    protected function lineModel(): ?string
    {
        return WorkOrderAdditionLine::class;
    }

    protected function lineFk(): ?string
    {
        return 'work_order_addition_id';
    }

    protected function relation(): ?string
    {
        return 'lines';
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
            throw StockException::invalid('Tanggal penambahan tidak boleh sebelum tanggal Pekerjaan Pesanan.', 'before_wo');
        }

        $lines = [];
        foreach (array_values($d['lines'] ?? []) as $i => $l) {
            $n = $i + 1;
            $item = $this->stockItem((int) $l['item_id'], $n);
            $wh = $this->activeWarehouse((int) $l['warehouse_id']);
            $lines[] = ['item_id' => (int) $item->getKey(), 'warehouse_id' => (int) $wh->getKey(), 'deskripsi' => $l['deskripsi'] ?? null, 'qty' => $this->positiveQty($l['qty'], "Baris {$n}")];
        }
        if ($lines === []) {
            throw StockException::invalid('Dokumen harus punya minimal satu baris.', 'no_lines');
        }

        return [['work_order_id' => (int) $wo->getKey(), 'tanggal' => $tanggal, 'memo' => $d['memo'] ?? null], $lines];
    }
}
