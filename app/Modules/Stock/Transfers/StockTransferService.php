<?php

namespace App\Modules\Stock\Transfers;

use App\Models\User;
use App\Modules\Accounting\Approval\ApprovalService;
use App\Modules\Accounting\Periods\PeriodService;
use App\Modules\Platform\Audit\AuditLogger;
use App\Modules\Stock\Models\Item;
use App\Modules\Stock\Models\StockTransfer;
use App\Modules\Stock\Models\StockTransferLine;
use App\Modules\Stock\Models\Warehouse;
use App\Modules\Stock\StockException;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Siklus Draft Pemindahan Barang. Posting/Void lewat orkestrator (documents/stock_transfer/{id}/post|void).
 * Qty dalam satuan dasar; satu barang hanya boleh satu baris per dokumen.
 */
class StockTransferService
{
    public const DOC = 'stock_transfer';

    public function __construct(private AuditLogger $audit, private PeriodService $periods)
    {
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date'],
            'gudang_asal_id' => ['required', 'integer'],
            'gudang_tujuan_id' => ['required', 'integer', 'different:gudang_asal_id'],
            'memo' => ['nullable', 'string', 'max:500'],
            'version' => ['sometimes', 'integer', 'min:1'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.qty' => ['required', 'regex:/^\d{1,14}(\.\d{1,4})?$/'],
            'lines.*.deskripsi' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function find(int $id): StockTransfer
    {
        return StockTransfer::query()->findOrFail($id)->load('lines');
    }

    public function create(array $data, User $user): StockTransfer
    {
        [$header, $lines] = $this->prepare($data);

        return DB::transaction(function () use ($header, $lines, $user) {
            $doc = StockTransfer::create($header + ['status' => 'draft', 'version' => 1, 'created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
            $this->writeLines($doc, $lines);
            $this->audit->log(self::DOC, (int) $doc->getKey(), 'create', null, $header + ['lines' => $lines], null, null, (int) $user->getKey());

            return $doc->load('lines');
        });
    }

    public function update(int $id, array $data, User $user): StockTransfer
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $doc = StockTransfer::query()->lockForUpdate()->findOrFail($id);
            $doc = app(ApprovalService::class)->releaseIfPending($doc, self::DOC);
            $this->assertDraft($doc);
            if (isset($data['version']) && (int) $data['version'] !== (int) $doc->version) {
                throw StockException::conflict();
            }

            [$header, $lines] = $this->prepare($data);
            $before = $doc->only(['tanggal', 'gudang_asal_id', 'gudang_tujuan_id', 'memo']);
            $doc->forceFill($header + ['version' => (int) $doc->version + 1, 'updated_by' => $user->getKey()])->save();
            StockTransferLine::query()->where('stock_transfer_id', $doc->getKey())->delete();
            $this->writeLines($doc, $lines);
            $this->audit->log(self::DOC, (int) $doc->getKey(), 'update', $before, $header + ['lines' => $lines], null, null, (int) $user->getKey());

            return $doc->load('lines');
        });
    }

    public function delete(int $id, User $user): void
    {
        DB::transaction(function () use ($id, $user) {
            $doc = StockTransfer::query()->lockForUpdate()->findOrFail($id);
            $this->assertDraft($doc);
            $this->audit->log(self::DOC, (int) $doc->getKey(), 'delete', $doc->getAttributes(), null, null, null, (int) $user->getKey());
            StockTransferLine::query()->where('stock_transfer_id', $doc->getKey())->delete();
            $doc->delete();
        });
    }

    private function assertDraft(StockTransfer $doc): void
    {
        if ($doc->status !== 'draft') {
            throw StockException::invalid('Dokumen yang sudah diposting atau dibatalkan tidak bisa diubah atau dihapus. Gunakan Void.', 'not_draft');
        }
    }

    /** @return array{0: array, 1: list<array>} */
    private function prepare(array $d): array
    {
        $tanggal = Carbon::parse($d['tanggal'])->toDateString();
        $this->periods->assertPostable($tanggal);

        if ((int) $d['gudang_asal_id'] === (int) $d['gudang_tujuan_id']) {
            throw StockException::invalid('Gudang asal dan tujuan tidak boleh sama.', 'same_warehouse');
        }
        foreach (['gudang_asal_id' => 'asal', 'gudang_tujuan_id' => 'tujuan'] as $f => $label) {
            $wh = Warehouse::query()->find((int) $d[$f]);
            if (! $wh) {
                throw StockException::invalid("Gudang {$label} tidak ditemukan.", 'warehouse_not_found');
            }
            if (! $wh->is_aktif) {
                throw StockException::inactive("Gudang {$label}", $wh->kode);
            }
        }

        $lines = [];
        $seen = [];
        foreach (array_values($d['lines'] ?? []) as $i => $l) {
            $n = $i + 1;
            $qty = bcadd((string) $l['qty'], '0', 4);
            if (bccomp($qty, '0', 4) <= 0) {
                throw StockException::invalid("Baris {$n}: qty harus lebih dari 0.", 'line_qty');
            }
            $item = Item::query()->find((int) $l['item_id']);
            if (! $item || ! $item->isBarang()) {
                throw StockException::invalid("Baris {$n}: barang tidak ditemukan atau bertipe jasa.", 'not_stock_item');
            }
            if (! $item->is_aktif) {
                throw StockException::inactive('Barang', $item->kode);
            }
            if (isset($seen[$item->getKey()])) {
                throw StockException::invalid("Baris {$n}: barang {$item->kode} sudah ada di baris lain; gabungkan qty-nya.", 'duplicate_item');
            }
            $seen[$item->getKey()] = true;
            $lines[] = ['item_id' => (int) $item->getKey(), 'deskripsi' => $l['deskripsi'] ?? null, 'qty' => $qty];
        }
        if ($lines === []) {
            throw StockException::invalid('Dokumen harus punya minimal satu baris.', 'no_lines');
        }

        return [['tanggal' => $tanggal, 'gudang_asal_id' => (int) $d['gudang_asal_id'], 'gudang_tujuan_id' => (int) $d['gudang_tujuan_id'], 'memo' => $d['memo'] ?? null], $lines];
    }

    private function writeLines(StockTransfer $doc, array $lines): void
    {
        foreach ($lines as $i => $l) {
            StockTransferLine::create(['stock_transfer_id' => $doc->getKey(), 'line_no' => $i + 1] + $l);
        }
    }
}
