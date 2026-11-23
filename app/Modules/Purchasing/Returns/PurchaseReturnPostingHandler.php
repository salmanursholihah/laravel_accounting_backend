<?php

namespace App\Modules\Purchasing\Returns;

use App\Models\User;
use App\Modules\Accounting\Posting\AbstractPostingHandler;
use App\Modules\Accounting\Posting\JournalRule;
use App\Modules\Accounting\Posting\PostingException;
use App\Modules\Accounting\Posting\PostingResult;
use App\Modules\Accounting\Posting\StockMovementResult;
use App\Modules\Accounting\Support\Money;
use App\Modules\Accounting\Tax\TaxCalculator;
use App\Modules\Purchasing\Invoices\PurchaseInvoiceService;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Stock\Models\Item;
use App\Modules\Stock\Models\ItemCategory;
use App\Modules\Stock\Models\StockLedgerEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Posting Retur Pembelian (Tahap 4 bagian 3). Satu jurnal:
 *  Dr Utang Usaha (total, subledger pemasok)
 *  Cr Persediaan per barang = qty x HARGA ASLI stok masuk faktur beli (bukan HPP rata-rata saat ini; stok keluar dengan harga asli)
 *  Cr akun biaya/HPP untuk baris jasa/akun . Cr PPN Masukan (hanya bila faktur asal dapat dikreditkan + ada no_faktur_pajak)
 *  +- Penyesuaian Persediaan = selisih nilai stok keluar vs nilai retur (pembulatan harga satuan)
 * sisa_tagihan faktur berkurang sebesar total retur (tidak boleh melebihi sisa utang).
 */
class PurchaseReturnPostingHandler extends AbstractPostingHandler
{
    public const DOC = 'purchase_return';

    public function journalRules(): array
    {
        return [
            new JournalRule(self::DOC, 'D', 'utang_usaha', '0', each: 'debit', group: 'main'),
            new JournalRule(self::DOC, 'K', 'persediaan', '0', each: 'kredit', group: 'main'),
        ];
    }

    public function docType(): string
    {
        return self::DOC;
    }

    public function feature(): string
    {
        return 'retur_pembelian';
    }

    public function find(int $id, bool $lock = false): Model
    {
        $q = PurchaseReturn::query();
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
        $inv = PurchaseInvoice::query()->find($doc->purchase_invoice_id);
        if (! $inv || $inv->status !== 'posted') {
            throw PostingException::rule('Faktur asal tidak ditemukan atau tidak berstatus posted.');
        }
        if (! Supplier::query()->where('contact_id', $doc->contact_id)->exists()) {
            throw PostingException::rule('Pemasok retur tidak ditemukan.');
        }
        foreach ($doc->lines as $l) {
            $src = DB::table('purchase_invoices_lines')->where('company_id', $doc->company_id)->where('id', $l->source_line_id)->first();
            $sisa = Money::sub((string) $src->qty, PurchaseReturnService::returnedQty((int) $l->source_line_id, (int) $doc->getKey()));
            if (Money::cmp((string) $l->qty, $sisa) > 0) {
                throw PostingException::rule("Baris {$l->line_no}: qty retur {$l->qty} melebihi sisa yang bisa diretur ({$sisa}).");
            }
        }
        $total = app(TaxCalculator::class)->calculate($this->taxInput($doc))['total'];
        if (Money::cmp($total, (string) $inv->sisa_tagihan) > 0) {
            throw PostingException::rule("Nilai retur {$total} melebihi sisa utang faktur {$inv->sisa_tagihan}.");
        }
    }

    public function taxInput(Model $doc): ?array
    {
        $inv = PurchaseInvoice::query()->findOrFail($doc->purchase_invoice_id);

        return [
            'tanggal' => $this->tanggal($doc), 'harga_termasuk_pajak' => (bool) $inv->harga_termasuk_pajak,
            'diskon_header' => (string) $doc->diskon, 'ongkir' => '0',
            'lines' => $doc->lines->values()->map(fn ($l) => [
                'qty' => (string) $l->qty, 'harga' => (string) $l->harga, 'diskon_persen' => (string) $l->diskon_persen, 'tax_code_id' => $l->tax_code_id,
            ])->all(),
        ];
    }

    public function stockMovements(Model $doc): array
    {
        $items = Item::query()->whereIn('id', $doc->lines->pluck('item_id')->filter()->all())->get()->keyBy('id');
        $out = [];
        foreach ($doc->lines as $l) {
            $item = $l->item_id ? $items[$l->item_id] : null;
            if ($item && $item->isBarang()) {
                $out[] = [
                    'item_id' => (int) $item->getKey(), 'warehouse_id' => (int) $l->warehouse_id, 'arah' => 'out',
                    'qty' => PurchaseInvoiceService::toBaseQty($item, $l->unit_id ? (int) $l->unit_id : null, (string) $l->qty),
                    'harga_satuan' => $this->costOfIn((int) $doc->purchase_invoice_id, (int) $item->getKey(), (int) $l->warehouse_id, $item->kode),
                ];
            }
        }

        return $out;
    }

    public function ruleContext(Model $doc, ?array $taxes, StockMovementResult $stock): array
    {
        $inv = PurchaseInvoice::query()->findOrFail($doc->purchase_invoice_id);
        $creditable = (bool) $inv->dapat_dikreditkan && trim((string) $inv->no_faktur_pajak) !== '';
        $items = Item::query()->whereIn('id', $doc->lines->pluck('item_id')->filter()->all())->get()->keyBy('id');
        $cats = ItemCategory::query()->whereIn('id', $items->pluck('category_id')->filter()->all())->get()->keyBy('id');
        $akun = fn (?Item $it, string $f) => $it?->{$f} ?: ($it?->category_id ? ($cats[$it->category_id]->{$f} ?? null) : null);

        $kredit = [];
        $nilai = []; // nilai stok keluar per barang (harga asli faktur)
        foreach ($stock->lines as $s) {
            $nilai[$s['item_id']] = Money::add($nilai[$s['item_id']] ?? '0', $s['nilai']);
        }
        foreach ($nilai as $itemId => $v) {
            $it = $items[$itemId];
            $accId = $akun($it, 'akun_persediaan_id');
            $kredit[] = ['amount' => $v, 'memo' => $it->kode] + ($accId ? ['account_id' => (int) $accId] : ['account_key' => 'persediaan']);
        }
        foreach ($doc->lines->values() as $i => $l) { // baris jasa/akun: biaya = DPP + pajak yang tidak dikreditkan
            $it = $l->item_id ? $items[$l->item_id] : null;
            if ($it && $it->isBarang()) {
                continue;
            }
            $non = '0';
            foreach ($taxes['lines'][$i]['pajak'] as $p) {
                if ($taxes['pajak'][$p['kode']]['jenis'] !== 'ppn' || ! $creditable) {
                    $non = Money::add($non, $p['pajak']);
                }
            }
            $accId = $l->account_id ?: $akun($it, 'akun_hpp_id');
            $kredit[] = ['amount' => Money::round(Money::add($taxes['lines'][$i]['dasar'], $non)), 'memo' => $l->deskripsi]
                + ($accId ? ['account_id' => (int) $accId] : ['account_key' => 'hpp']);
        }
        if ($creditable) {
            foreach ($taxes['pajak'] as $kode => $p) {
                if ($p['jenis'] === 'ppn' && Money::cmp($p['pajak'], '0') > 0) {
                    $kredit[] = $p['akun_pembelian_id']
                        ? ['amount' => $p['pajak'], 'account_id' => (int) $p['akun_pembelian_id'], 'memo' => $kode]
                        : ['amount' => $p['pajak'], 'account_key' => 'ppn_masukan', 'memo' => $kode];
                }
            }
        }

        $sup = Supplier::query()->where('contact_id', $doc->contact_id)->first();
        $debit = [['amount' => $taxes['total'], 'contact_id' => (int) $doc->contact_id, 'memo' => $doc->memo]
            + ($sup?->akun_utang_override_id ? ['account_id' => (int) $sup->akun_utang_override_id] : ['account_key' => 'utang_usaha'])];

        // selisih nilai stok keluar (harga asli) vs nilai retur: ke Penyesuaian Persediaan (Tahap 4 bagian 5)
        $residual = Money::round(Money::sub($taxes['total'], Money::sum(array_column($kredit, 'amount'))));
        if (Money::cmp($residual, '0') > 0) {
            $kredit[] = ['amount' => $residual, 'account_key' => 'penyesuaian_persediaan', 'memo' => 'Selisih nilai retur'];
        } elseif (Money::cmp($residual, '0') < 0) {
            $debit[] = ['amount' => Money::sub('0', $residual), 'account_key' => 'penyesuaian_persediaan', 'memo' => 'Selisih nilai retur'];
        }

        return ['lists' => ['debit' => $debit, 'kredit' => $kredit], 'contact_id' => (int) $doc->contact_id];
    }

    public function markPosted(Model $doc, PostingResult $result, User $user): void
    {
        $t = $result->taxes;
        foreach ($doc->lines->values() as $i => $l) {
            $l->forceFill(['jumlah' => $t['lines'][$i]['netto'], 'qty_terpenuhi' => $l->qty, 'qty_sisa' => '0'])->save();
        }

        $inv = PurchaseInvoice::query()->lockForUpdate()->findOrFail($doc->purchase_invoice_id);
        if (Money::cmp($t['total'], (string) $inv->sisa_tagihan) > 0) {
            throw PostingException::rule("Nilai retur {$t['total']} melebihi sisa utang faktur {$inv->sisa_tagihan}.");
        }
        $sisa = Money::round(Money::sub((string) $inv->sisa_tagihan, $t['total']));
        $inv->forceFill([
            'sisa_tagihan' => $sisa,
            'status_pembayaran' => Money::isZero($sisa) ? 'lunas' : (Money::isZero((string) $inv->total_dibayar) ? 'belum' : 'sebagian'),
            'updated_by' => $user->getKey(),
        ])->save();

        $doc->forceFill([
            'nomor' => $result->nomor, 'status' => 'posted', 'subtotal' => $t['subtotal'], 'diskon' => $t['diskon_header'],
            'dpp' => $t['dpp'], 'total_pajak' => $t['total_pajak'], 'total' => $t['total'],
            'journal_id' => $result->journalIds[0] ?? null, 'diposting_oleh' => $user->getKey(), 'diposting_pada' => now(), 'updated_by' => $user->getKey(),
        ])->save();

        $rows = [];
        foreach ($doc->lines->values() as $i => $l) {
            foreach ($t['lines'][$i]['pajak'] as $p) {
                $rows[] = [
                    'company_id' => $doc->company_id, 'doc_type' => self::DOC, 'doc_id' => $doc->getKey(), 'line_id' => $l->getKey(),
                    'tax_code_id' => $p['tax_code_id'], 'dpp' => $p['dpp'], 'tarif' => $p['tarif'], 'nominal' => $p['pajak'],
                    'created_by' => $user->getKey(), 'created_at' => now(), 'updated_by' => $user->getKey(), 'updated_at' => now(),
                ];
            }
        }
        if ($rows) {
            DB::table('document_taxes')->insert($rows);
        }
    }

    /** Void: sisa utang faktur dikembalikan. */
    public function restoreSources(Model $doc): void
    {
        $inv = PurchaseInvoice::query()->lockForUpdate()->findOrFail($doc->purchase_invoice_id);
        $sisa = Money::round(Money::add((string) $inv->sisa_tagihan, (string) $doc->total));
        $inv->forceFill([
            'sisa_tagihan' => $sisa,
            'status_pembayaran' => Money::isZero((string) $inv->total_dibayar) ? 'belum' : (Money::isZero($sisa) ? 'lunas' : 'sebagian'),
        ])->save();
    }

    public function markVoid(Model $doc, string $reason, User $user): void
    {
        $doc->forceFill([
            'status' => 'void', 'void_oleh' => $user->getKey(), 'void_pada' => now(), 'alasan_void' => $reason, 'updated_by' => $user->getKey(),
        ])->save();
    }

    public function eventPayload(Model $doc): array
    {
        return ['contact_id' => (int) $doc->contact_id, 'total' => (string) $doc->total, 'purchase_invoice_id' => (int) $doc->purchase_invoice_id];
    }

    public function journalMemo(Model $doc): ?string
    {
        return $doc->memo ?: $doc->alasan;
    }

    /** Harga satuan rata-rata tertimbang stok MASUK faktur beli asal (bukan pembalik): dasar nilai stok keluar retur pembelian. */
    private function costOfIn(int $invoiceId, int $itemId, int $warehouseId, string $kode): string
    {
        $rows = StockLedgerEntry::query()->where('source_type', 'purchase_invoice')->where('source_id', $invoiceId)
            ->where('item_id', $itemId)->where('warehouse_id', $warehouseId)->whereNull('reversed_of_id')->where('qty_masuk', '>', 0)->get();
        $qty = Money::sum($rows->pluck('qty_masuk')->map(fn ($v) => (string) $v)->all());
        if ($rows->isEmpty() || Money::isZero($qty)) {
            throw PostingException::rule("Harga asal barang {$kode} pada faktur beli tidak ditemukan di buku stok; retur tidak bisa menilai stok keluar.");
        }

        return Money::round(Money::div(Money::sum($rows->pluck('nilai')->map(fn ($v) => (string) $v)->all()), $qty));
    }
}
