<?php

namespace App\Modules\Stock\WorkOrders;

use App\Models\User;
use App\Modules\Accounting\Posting\AbstractPostingHandler;
use App\Modules\Accounting\Posting\JournalRule;
use App\Modules\Accounting\Posting\PostingException;
use App\Modules\Accounting\Posting\PostingResult;
use App\Modules\Accounting\Posting\StockMovementResult;
use App\Modules\Accounting\Support\Money;
use App\Modules\Stock\Models\WorkOrder;
use App\Modules\Stock\Models\WorkOrderAddition;
use App\Modules\Stock\Models\WorkOrderAdditionLine;
use App\Modules\Stock\Models\WorkOrderCompletion;
use App\Modules\Stock\Models\WorkOrderMaterial;
use Illuminate\Database\Eloquent\Model;

/**
 * Penyelesaian: barang jadi masuk stok dengan biaya = seluruh bahan Pekerjaan Pesanan (awal + tambahan, nilai saat keluar) / qty hasil.
 * Jurnal: Dr Persediaan Barang Jadi, Cr Barang Dalam Proses (nilai dari mutasi stok). Biaya tenaga kerja/overhead belum ada.
 */
class WorkOrderCompletionPostingHandler extends AbstractPostingHandler
{
    public function journalRules(): array
    {
        $d = WorkOrderCompletionService::DOC;

        return [
            new JournalRule($d, 'D', 'persediaan_barang_jadi', '0', each: 'jadi'),
            new JournalRule($d, 'K', 'barang_dalam_proses', '0', each: 'bdp'),
        ];
    }

    public function docType(): string
    {
        return WorkOrderCompletionService::DOC;
    }

    public function feature(): string
    {
        return 'pekerjaan_pesanan';
    }

    public function find(int $id, bool $lock = false): Model
    {
        $q = WorkOrderCompletion::query();
        if ($lock) {
            $q->lockForUpdate();
        }

        return $q->findOrFail($id);
    }

    public function tanggal(Model $doc): string
    {
        return $doc->tanggal->toDateString();
    }

    public function status(Model $doc): string
    {
        return (string) $doc->status;
    }

    /** Total bahan yang sudah keluar untuk pekerjaan ini (bahan awal + penambahan Posted). */
    private function bahanTotal(int $woId): string
    {
        $awal = WorkOrderMaterial::query()->where('work_order_id', $woId)->pluck('nilai')->map(fn ($v) => (string) $v);
        $addIds = WorkOrderAddition::query()->where('work_order_id', $woId)->where('status', 'posted')->pluck('id');
        $tambah = WorkOrderAdditionLine::query()->whereIn('work_order_addition_id', $addIds)->pluck('nilai')->map(fn ($v) => (string) $v);

        return Money::sum($awal->merge($tambah));
    }

    public function validate(Model $doc, User $user): void
    {
        $wo = WorkOrder::query()->lockForUpdate()->find($doc->work_order_id);
        if (! $wo || $wo->status !== 'posted' || $wo->is_selesai) {
            throw PostingException::rule('Pekerjaan Pesanan harus berstatus Posted dan belum selesai.');
        }
        if (Money::cmp($this->bahanTotal((int) $wo->getKey()), '0') <= 0) {
            throw PostingException::rule('Nilai bahan Pekerjaan Pesanan nol; barang jadi tidak bisa dinilai.');
        }
    }

    public function stockMovements(Model $doc): array
    {
        $wo = WorkOrder::query()->findOrFail($doc->work_order_id);
        $harga = Money::round(Money::div($this->bahanTotal((int) $wo->getKey()), (string) $doc->qty_hasil));

        return [['item_id' => (int) $wo->item_hasil_id, 'warehouse_id' => (int) $doc->warehouse_id, 'arah' => 'in', 'qty' => (string) $doc->qty_hasil, 'harga_satuan' => $harga]];
    }

    public function ruleContext(Model $doc, ?array $taxes, StockMovementResult $stock): array
    {
        $rows = array_map(fn ($s) => ['amount' => $s['nilai'], 'account_id' => null, 'memo' => 'Penyelesaian pekerjaan'], $stock->lines);

        return ['lists' => ['jadi' => $rows, 'bdp' => $rows]];
    }

    public function markPosted(Model $doc, PostingResult $result, User $user): void
    {
        $s = $result->stock->lines[0];
        $doc->forceFill([
            'nomor' => $result->nomor, 'status' => 'posted', 'journal_id' => $result->journalIds[0] ?? null,
            'harga_satuan' => $s['harga_satuan'], 'nilai' => $s['nilai'],
            'diposting_oleh' => $user->getKey(), 'diposting_pada' => now(), 'updated_by' => $user->getKey(),
        ])->save();
        WorkOrder::query()->whereKey($doc->work_order_id)->update(['is_selesai' => true, 'tanggal_selesai' => $doc->tanggal->toDateString()]);
    }

    /** Void penyelesaian: pekerjaan kembali berjalan. */
    public function restoreSources(Model $doc): void
    {
        WorkOrder::query()->whereKey($doc->work_order_id)->update(['is_selesai' => false, 'tanggal_selesai' => null]);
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
