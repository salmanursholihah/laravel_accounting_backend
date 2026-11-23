<?php

namespace App\Modules\Stock\WorkOrders;

use App\Models\User;
use App\Modules\Accounting\Posting\AbstractPostingHandler;
use App\Modules\Accounting\Posting\JournalRule;
use App\Modules\Accounting\Posting\PostingException;
use App\Modules\Accounting\Posting\PostingResult;
use App\Modules\Accounting\Posting\StockMovementResult;
use App\Modules\Stock\Models\Item;
use App\Modules\Stock\Models\ItemCategory;
use Illuminate\Database\Eloquent\Model;

/**
 * Dasar untuk dokumen yang mengeluarkan bahan ke Barang Dalam Proses (Pekerjaan Pesanan dan Penambahan Bahan Baku):
 * Dr Barang Dalam Proses, Cr Persediaan (akun persediaan: barang -> kategori -> default). Nilai dari mutasi stok (ALG-05).
 */
abstract class MaterialIssuePostingHandler extends AbstractPostingHandler
{
    /** @return class-string<Model> */
    abstract protected function modelClass(): string;

    abstract protected function relationName(): string;

    /** Pemeriksaan tambahan saat posting. */
    protected function assertReady(Model $doc): void
    {
    }

    public function journalRules(): array
    {
        $d = $this->docType();

        return [
            new JournalRule($d, 'D', 'barang_dalam_proses', '0', each: 'bdp'),
            new JournalRule($d, 'K', 'persediaan', '0', each: 'persediaan'),
        ];
    }

    public function find(int $id, bool $lock = false): Model
    {
        $q = ($this->modelClass())::query();
        if ($lock) {
            $q->lockForUpdate();
        }

        return $q->findOrFail($id)->load($this->relationName());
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
        if ($doc->{$this->relationName()}->isEmpty()) {
            throw PostingException::rule('Dokumen tidak punya baris bahan.');
        }
        $this->assertReady($doc);
    }

    public function stockMovements(Model $doc): array
    {
        return $doc->{$this->relationName()}->map(fn ($l) => [
            'item_id' => (int) $l->item_id, 'warehouse_id' => (int) $l->warehouse_id, 'arah' => 'out', 'qty' => (string) $l->qty,
        ])->all();
    }

    public function ruleContext(Model $doc, ?array $taxes, StockMovementResult $stock): array
    {
        $items = Item::query()->whereIn('id', array_column($stock->lines, 'item_id'))->get()->keyBy('id');
        $cats = ItemCategory::query()->whereIn('id', $items->pluck('category_id')->filter()->all())->get()->keyBy('id');

        $lists = ['bdp' => [], 'persediaan' => []];
        foreach ($stock->lines as $s) {
            $item = $items[$s['item_id']];
            $akun = $item->akun_persediaan_id ?? ($item->category_id ? $cats[$item->category_id]->akun_persediaan_id : null);
            $memo = $item->kode . ' ' . $item->nama;
            $lists['bdp'][] = ['amount' => $s['nilai'], 'account_id' => null, 'memo' => $memo];
            $lists['persediaan'][] = ['amount' => $s['nilai'], 'account_id' => $akun, 'memo' => $memo];
        }

        return ['lists' => $lists];
    }

    public function markPosted(Model $doc, PostingResult $result, User $user): void
    {
        // nilai tiap baris dari hasil mutasi; baris dengan barang+gudang sama dipasangkan menurut urutan dokumen
        $queue = [];
        foreach ($result->stock->lines as $s) {
            $queue[$s['item_id'] . '-' . $s['warehouse_id']][] = $s['nilai'];
        }
        foreach ($doc->{$this->relationName()} as $l) {
            $l->forceFill(['nilai' => array_shift($queue[$l->item_id . '-' . $l->warehouse_id]) ?? '0'])->save();
        }

        $doc->forceFill([
            'nomor' => $result->nomor, 'status' => 'posted', 'journal_id' => $result->journalIds[0] ?? null,
            'diposting_oleh' => $user->getKey(), 'diposting_pada' => now(), 'updated_by' => $user->getKey(),
        ])->save();
    }

    public function markVoid(Model $doc, string $reason, User $user): void
    {
        $doc->forceFill(['status' => 'void', 'void_oleh' => $user->getKey(), 'void_pada' => now(), 'alasan_void' => $reason, 'updated_by' => $user->getKey()])->save();
    }

    public function journalMemo(Model $doc): ?string
    {
        return $doc->memo;
    }
}
