<?php

namespace App\Modules\Stock\Opname;

use App\Models\User;
use App\Modules\Accounting\Posting\AbstractPostingHandler;
use App\Modules\Accounting\Posting\JournalRule;
use App\Modules\Accounting\Posting\PostingException;
use App\Modules\Accounting\Posting\PostingResult;
use App\Modules\Accounting\Posting\StockMovementResult;
use App\Modules\Stock\Models\Item;
use App\Modules\Stock\Models\ItemCategory;
use App\Modules\Stock\Models\StockOpnameOrder;
use App\Modules\Stock\Models\StockOpnameResult;
use Illuminate\Database\Eloquent\Model;

/**
 * Posting Hasil Stok Opname: selisih (fisik - sistem) menjadi mutasi stok dan jurnal yang sama dengan Penyesuaian
 * Persediaan (selisih + : Dr Persediaan / Cr Penyesuaian Persediaan; selisih - : kebalikannya). Barang selisih 0 dilewati.
 * Setelah posting Perintah menjadi selesai; void Hasil mengembalikan Perintah ke berjalan.
 */
class OpnameResultPostingHandler extends AbstractPostingHandler
{
    public function journalRules(): array
    {
        $d = OpnameResultService::DOC;

        return [
            new JournalRule($d, 'D', 'persediaan', '0', each: 'masuk_persediaan'),
            new JournalRule($d, 'K', 'penyesuaian_persediaan', '0', each: 'masuk_lawan'),
            new JournalRule($d, 'D', 'penyesuaian_persediaan', '0', each: 'keluar_lawan'),
            new JournalRule($d, 'K', 'persediaan', '0', each: 'keluar_persediaan'),
        ];
    }

    public function docType(): string
    {
        return OpnameResultService::DOC;
    }

    public function feature(): string
    {
        return 'hasil_stok_opname';
    }

    public function find(int $id, bool $lock = false): Model
    {
        $q = StockOpnameResult::query();
        if ($lock) {
            $q->lockForUpdate();
        }

        return $q->findOrFail($id)->load('lines');
    }

    public function tanggal(Model $doc): string
    {
        return $doc->tanggal->toDateString();
    }

    public function status(Model $doc): string
    {
        return (string) $doc->status;
    }

    public function validate(Model $doc, User $user): void
    {
        if ($doc->lines->isEmpty()) {
            throw PostingException::rule('Dokumen tidak punya baris.');
        }
        $order = StockOpnameOrder::query()->find($doc->order_id);
        if (! $order || $order->status !== 'berjalan') {
            throw PostingException::rule('Perintah Stok Opname sudah tidak berjalan.');
        }
    }

    public function stockMovements(Model $doc): array
    {
        $m = [];
        foreach ($doc->lines as $l) {
            $sel = (string) $l->qty_selisih;
            if (bccomp($sel, '0', 4) === 0) {
                continue;
            }
            $m[] = bccomp($sel, '0', 4) > 0
                ? ['item_id' => (int) $l->item_id, 'warehouse_id' => (int) $doc->warehouse_id, 'arah' => 'in', 'qty' => $sel, 'harga_satuan' => $l->harga_satuan === null ? null : (string) $l->harga_satuan]
                : ['item_id' => (int) $l->item_id, 'warehouse_id' => (int) $doc->warehouse_id, 'arah' => 'out', 'qty' => ltrim($sel, '-')];
        }

        return $m;
    }

    public function ruleContext(Model $doc, ?array $taxes, StockMovementResult $stock): array
    {
        $items = Item::query()->whereIn('id', array_column($stock->lines, 'item_id'))->get()->keyBy('id');
        $cats = ItemCategory::query()->whereIn('id', $items->pluck('category_id')->filter()->all())->get()->keyBy('id');

        $lists = ['masuk_persediaan' => [], 'masuk_lawan' => [], 'keluar_lawan' => [], 'keluar_persediaan' => []];
        foreach ($stock->lines as $s) {
            $item = $items[$s['item_id']];
            $akun = $item->akun_persediaan_id ?? ($item->category_id ? $cats[$item->category_id]->akun_persediaan_id : null);
            $row = ['amount' => $s['nilai'], 'account_id' => $akun, 'memo' => $item->kode . ' ' . $item->nama];

            if ($s['arah'] === 'in') {
                $lists['masuk_persediaan'][] = $row;
                $lists['masuk_lawan'][] = ['account_id' => null] + $row;
            } else {
                $lists['keluar_persediaan'][] = $row;
                $lists['keluar_lawan'][] = ['account_id' => null] + $row;
            }
        }

        return ['lists' => $lists];
    }

    public function markPosted(Model $doc, PostingResult $result, User $user): void
    {
        $queue = [];
        foreach ($result->stock->lines as $s) {
            $queue[$s['item_id']][] = $s['nilai'];
        }
        foreach ($doc->lines as $l) {
            $l->forceFill(['nilai' => isset($queue[$l->item_id]) ? (array_shift($queue[$l->item_id]) ?? '0') : '0'])->save();
        }

        $doc->forceFill([
            'nomor' => $result->nomor, 'status' => 'posted', 'journal_id' => $result->journalIds[0] ?? null,
            'diposting_oleh' => $user->getKey(), 'diposting_pada' => now(), 'updated_by' => $user->getKey(),
        ])->save();

        StockOpnameOrder::query()->whereKey($doc->order_id)->update(['status' => 'selesai', 'updated_by' => $user->getKey(), 'updated_at' => now()]);
    }

    public function restoreSources(Model $doc): void
    {
        StockOpnameOrder::query()->whereKey($doc->order_id)->update(['status' => 'berjalan', 'updated_at' => now()]);
    }

    public function markVoid(Model $doc, string $reason, User $user): void
    {
        $doc->forceFill(['status' => 'void', 'void_oleh' => $user->getKey(), 'void_pada' => now(), 'alasan_void' => $reason, 'updated_by' => $user->getKey()])->save();
    }

    public function eventPayload(Model $doc): array
    {
        return ['warehouse_id' => (int) $doc->warehouse_id, 'order_id' => (int) $doc->order_id];
    }

    public function journalMemo(Model $doc): ?string
    {
        return $doc->memo ?: 'Stok opname';
    }
}
