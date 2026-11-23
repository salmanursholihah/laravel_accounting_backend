<?php

namespace App\Modules\Stock\WorkOrders;

use App\Models\User;
use App\Modules\Accounting\Periods\PeriodService;
use App\Modules\Accounting\Support\DraftService;
use App\Modules\Stock\Models\WorkOrder;
use App\Modules\Stock\Models\WorkOrderMaterial;
use App\Modules\Stock\StockException;
use App\Modules\Stock\Support\ChecksStockLines;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Pekerjaan Pesanan (UC-52), tanpa BOM: bahan baku diinput manual. Posting = bahan keluar (Dr Barang Dalam Proses, Cr Persediaan).
 * Penambahan bahan dan penyelesaian adalah dokumen sendiri (lihat WorkOrderAdditionService, WorkOrderCompletionService).
 */
class WorkOrderService extends DraftService
{
    use ChecksStockLines;

    public const DOC = 'work_order';

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date'],
            'item_hasil_id' => ['required', 'integer'],
            'warehouse_hasil_id' => ['required', 'integer'],
            'qty_rencana' => ['required', 'regex:/^\d{1,14}(\.\d{1,4})?$/'],
            'memo' => ['nullable', 'string', 'max:500'],
            'version' => ['sometimes', 'integer', 'min:1'],
            'materials' => ['required', 'array', 'min:1', 'max:200'],
            'materials.*.item_id' => ['required', 'integer'],
            'materials.*.warehouse_id' => ['required', 'integer'],
            'materials.*.qty' => ['required', 'regex:/^\d{1,14}(\.\d{1,4})?$/'],
            'materials.*.deskripsi' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function docType(): string
    {
        return self::DOC;
    }

    protected function model(): string
    {
        return WorkOrder::class;
    }

    protected function lineModel(): ?string
    {
        return WorkOrderMaterial::class;
    }

    protected function lineFk(): ?string
    {
        return 'work_order_id';
    }

    protected function relation(): ?string
    {
        return 'materials';
    }

    protected function usesApproval(): bool
    {
        return true;
    }

    protected function prepare(array $d, User $user, ?Model $existing): array
    {
        $tanggal = Carbon::parse($d['tanggal'])->toDateString();
        app(PeriodService::class)->assertPostable($tanggal);

        $hasil = $this->stockItem((int) $d['item_hasil_id'], 0);
        $whHasil = $this->activeWarehouse((int) $d['warehouse_hasil_id'], 'Gudang hasil');

        $lines = [];
        foreach (array_values($d['materials'] ?? []) as $i => $l) {
            $n = $i + 1;
            $item = $this->stockItem((int) $l['item_id'], $n);
            $wh = $this->activeWarehouse((int) $l['warehouse_id']);
            $lines[] = ['item_id' => (int) $item->getKey(), 'warehouse_id' => (int) $wh->getKey(), 'deskripsi' => $l['deskripsi'] ?? null, 'qty' => $this->positiveQty($l['qty'], "Baris {$n}")];
        }
        if ($lines === []) {
            throw StockException::invalid('Pekerjaan Pesanan harus punya minimal satu bahan baku.', 'no_lines');
        }

        return [[
            'tanggal' => $tanggal, 'item_hasil_id' => (int) $hasil->getKey(), 'warehouse_hasil_id' => (int) $whHasil->getKey(),
            'qty_rencana' => $this->positiveQty($d['qty_rencana'], 'Qty rencana'), 'memo' => $d['memo'] ?? null,
        ], $lines];
    }
}
