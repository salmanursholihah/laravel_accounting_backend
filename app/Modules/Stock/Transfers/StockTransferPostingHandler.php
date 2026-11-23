<?php

namespace App\Modules\Stock\Transfers;

use App\Models\User;
use App\Modules\Accounting\Posting\AbstractPostingHandler;
use App\Modules\Accounting\Posting\JournalRule;
use App\Modules\Accounting\Posting\PostingException;
use App\Modules\Accounting\Posting\PostingResult;
use App\Modules\Accounting\Posting\StockMovementResult;
use App\Modules\Accounting\Support\Money;
use App\Modules\Platform\Tenancy\CurrentCompany;
use App\Modules\Stock\Models\StockTransfer;
use App\Modules\Stock\StockException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Posting Pemindahan Barang: stok asal keluar, stok tujuan masuk dengan HPP asal yang sama (ALG-05), tanpa jurnal
 * (akun persediaan tidak dipisah per gudang). Mesin jurnal menolak doc_type tanpa aturan, jadi didaftarkan dua aturan
 * "kosong" yang hanya aktif bila flag ada_jurnal benar (selalu salah di sini) sehingga tidak ada jurnal terbentuk.
 */
class StockTransferPostingHandler extends AbstractPostingHandler
{
    public function journalRules(): array
    {
        $d = StockTransferService::DOC;

        return [
            new JournalRule($d, 'D', 'persediaan', '0', when: 'ada_jurnal'),
            new JournalRule($d, 'K', 'persediaan', '0', when: 'ada_jurnal'),
        ];
    }

    public function docType(): string
    {
        return StockTransferService::DOC;
    }

    public function feature(): string
    {
        return 'pemindahan_barang';
    }

    public function find(int $id, bool $lock = false): Model
    {
        $q = StockTransfer::query();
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
    }

    /**
     * Dipanggil orkestrator di dalam transaksi posting. Baris saldo asal dikunci di sini supaya HPP yang dibaca sama
     * dengan yang dipakai gerakan keluar oleh mesin stok (kunci ditahan sampai commit). Harga masuk di tujuan =
     * harga keluar di asal; menghabiskan stok memakai nilai_saldo/qty (sama dengan aturan mesin stok).
     */
    public function stockMovements(Model $doc): array
    {
        $cid = app(CurrentCompany::class)->id();
        $out = [];
        foreach ($doc->lines as $l) {
            $bal = DB::table('stock_balances')->where('company_id', $cid)->where('item_id', $l->item_id)
                ->where('warehouse_id', $doc->gudang_asal_id)->lockForUpdate()->first();
            $qty = (string) $l->qty;
            $hpp = $bal ? (string) $bal->hpp_rata_rata : '0';
            if (! $bal || Money::cmp($hpp, '0') <= 0) {
                throw StockException::invalid('Stok asal untuk barang ID ' . $l->item_id . ' kosong atau belum punya HPP; tidak ada yang bisa dipindahkan.', 'transfer_no_cost');
            }
            $harga = (Money::cmp($qty, (string) $bal->qty_saldo) === 0 && Money::cmp($qty, '0') > 0)
                ? Money::round(Money::div((string) $bal->nilai_saldo, $qty))
                : Money::round($hpp);

            $out[] = ['item_id' => (int) $l->item_id, 'warehouse_id' => (int) $doc->gudang_asal_id, 'arah' => 'out', 'qty' => $qty];
            $out[] = ['item_id' => (int) $l->item_id, 'warehouse_id' => (int) $doc->gudang_tujuan_id, 'arah' => 'in', 'qty' => $qty, 'harga_satuan' => $harga];
        }

        return $out;
    }

    public function ruleContext(Model $doc, ?array $taxes, StockMovementResult $stock): array
    {
        return ['flags' => ['ada_jurnal' => false]];
    }

    public function markPosted(Model $doc, PostingResult $result, User $user): void
    {
        $out = [];
        foreach ($result->stock->lines as $s) {
            if ($s['arah'] === 'out') {
                $out[$s['item_id']] = $s;
            }
        }
        foreach ($doc->lines as $l) {
            $s = $out[$l->item_id] ?? null;
            $l->forceFill(['harga_satuan' => $s['harga_satuan'] ?? '0', 'nilai' => $s['nilai'] ?? '0'])->save();
        }

        $doc->forceFill([
            'nomor' => $result->nomor, 'status' => 'posted',
            'diposting_oleh' => $user->getKey(), 'diposting_pada' => now(), 'updated_by' => $user->getKey(),
        ])->save();
    }

    public function markVoid(Model $doc, string $reason, User $user): void
    {
        $doc->forceFill(['status' => 'void', 'void_oleh' => $user->getKey(), 'void_pada' => now(), 'alasan_void' => $reason, 'updated_by' => $user->getKey()])->save();
    }

    public function eventPayload(Model $doc): array
    {
        return ['gudang_asal_id' => (int) $doc->gudang_asal_id, 'gudang_tujuan_id' => (int) $doc->gudang_tujuan_id];
    }
}
