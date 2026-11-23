<?php

namespace App\Modules\Stock\ItemRequests;

use App\Models\User;
use App\Modules\Accounting\Support\DraftService;
use App\Modules\Stock\Models\ItemRequest;
use App\Modules\Stock\Models\ItemRequestLine;
use App\Modules\Stock\StockException;
use App\Modules\Stock\Support\ChecksStockLines;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/** Permintaan Barang (UC-48): Draft -> Open -> Closed / Canceled. Tanpa jurnal dan tanpa mutasi stok. */
class ItemRequestService extends DraftService
{
    use ChecksStockLines;

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date'],
            'kebutuhan_tanggal' => ['nullable', 'date', 'after_or_equal:tanggal'],
            'warehouse_id' => ['nullable', 'integer'],
            'keterangan' => ['nullable', 'string', 'max:500'],
            'version' => ['sometimes', 'integer', 'min:1'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.qty' => ['required', 'regex:/^\d{1,14}(\.\d{1,4})?$/'],
            'lines.*.deskripsi' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function docType(): string
    {
        return 'item_request';
    }

    protected function model(): string
    {
        return ItemRequest::class;
    }

    protected function lineModel(): ?string
    {
        return ItemRequestLine::class;
    }

    protected function lineFk(): ?string
    {
        return 'item_request_id';
    }

    protected function relation(): ?string
    {
        return 'lines';
    }

    protected function prepare(array $d, User $user, ?Model $existing): array
    {
        $wh = ! empty($d['warehouse_id']) ? (int) $this->activeWarehouse((int) $d['warehouse_id'])->getKey() : null;

        $lines = [];
        foreach (array_values($d['lines'] ?? []) as $i => $l) {
            $n = $i + 1;
            $item = $this->stockItem((int) $l['item_id'], $n);
            $lines[] = ['item_id' => (int) $item->getKey(), 'deskripsi' => $l['deskripsi'] ?? null, 'qty' => $this->positiveQty($l['qty'], "Baris {$n}")];
        }
        if ($lines === []) {
            throw StockException::invalid('Dokumen harus punya minimal satu baris.', 'no_lines');
        }

        return [[
            'tanggal' => Carbon::parse($d['tanggal'])->toDateString(),
            'kebutuhan_tanggal' => ! empty($d['kebutuhan_tanggal']) ? Carbon::parse($d['kebutuhan_tanggal'])->toDateString() : null,
            'warehouse_id' => $wh, 'keterangan' => $d['keterangan'] ?? null,
            'pemohon_id' => $existing?->pemohon_id ?? $user->getKey(),
        ], $lines];
    }

    public function open(int $id, User $user): Model
    {
        return $this->move($id, ['draft'], 'open', $user, 'open', ['dibuka_pada' => now()], true);
    }

    public function close(int $id, User $user): Model
    {
        return $this->move($id, ['open'], 'closed', $user, 'close', ['ditutup_pada' => now()]);
    }

    public function cancel(int $id, string $reason, User $user): Model
    {
        return $this->move($id, ['open'], 'canceled', $user, 'cancel', ['alasan_batal' => $reason, 'ditutup_pada' => now()]);
    }
}
