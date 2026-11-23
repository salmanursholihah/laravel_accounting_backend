<?php

namespace App\Modules\Sales\Returns;

use App\Models\User;
use App\Modules\Accounting\Posting\AbstractPostingHandler;
use App\Modules\Accounting\Posting\JournalRule;
use App\Modules\Accounting\Posting\PostingException;
use App\Modules\Accounting\Posting\PostingResult;
use App\Modules\Accounting\Posting\StockMovementResult;
use App\Modules\Accounting\Support\Money;
use App\Modules\Accounting\Tax\TaxCalculator;
use App\Modules\Sales\Invoices\SalesInvoiceService;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Stock\Ledger\StockLedgerService;
use App\Modules\Stock\Models\Item;
use App\Modules\Stock\Models\ItemCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Posting Retur Penjualan (Tahap 4 bagian 3). Dua jurnal dalam satu transaksi:
 *  main : Dr Retur Penjualan (DPP bersih) . Dr PPN Keluaran/PPnBM . Cr Piutang Usaha (total, subledger pelanggan) . +- Pembulatan
 *  cogs : Dr Persediaan . Cr HPP per barang; nilai = qty x HPP ASLI faktur (StockLedgerService::costOfOut), bukan HPP rata-rata saat ini
 * Jenis koreksi:
 *  kurangi_piutang  : sisa_tagihan faktur berkurang sebesar total retur (tidak boleh melebihi sisa tagihan)
 *  kredit_pelanggan : jurnal sama, sisa faktur tidak berubah, dan dibuat baris customer_credits (saldo kredit pelanggan)
 */
class SalesReturnPostingHandler extends AbstractPostingHandler
{
    public const DOC = 'sales_return';

    public function journalRules(): array
    {
        return [
            new JournalRule(self::DOC, 'D', 'retur_penjualan', '0', each: 'debit', group: 'main'),
            new JournalRule(self::DOC, 'K', 'piutang_usaha', '0', each: 'kredit', group: 'main'),
            new JournalRule(self::DOC, 'D', 'persediaan', '0', each: 'inv_debit', group: 'cogs'),
            new JournalRule(self::DOC, 'K', 'hpp', '0', each: 'inv_kredit', group: 'cogs'),
        ];
    }

    public function docType(): string
    {
        return self::DOC;
    }

    public function feature(): string
    {
        return 'retur_penjualan';
    }

    public function find(int $id, bool $lock = false): Model
    {
        $q = SalesReturn::query();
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
        $inv = SalesInvoice::query()->find($doc->sales_invoice_id);
        if (! $inv || $inv->status !== 'posted') {
            throw PostingException::rule('Faktur asal tidak ditemukan atau tidak berstatus posted.');
        }
        if (! Customer::query()->where('contact_id', $doc->contact_id)->exists()) {
            throw PostingException::rule('Pelanggan retur tidak ditemukan.');
        }
        foreach ($doc->lines as $l) { // cek ulang batas qty: retur lain mungkin diposting sejak draft dibuat
            $src = DB::table('sales_invoices_lines')->where('company_id', $doc->company_id)->where('id', $l->source_line_id)->first();
            $sisa = Money::sub((string) $src->qty, SalesReturnService::returnedQty((int) $l->source_line_id, (int) $doc->getKey()));
            if (Money::cmp((string) $l->qty, $sisa) > 0) {
                throw PostingException::rule("Baris {$l->line_no}: qty retur {$l->qty} melebihi sisa yang bisa diretur ({$sisa}).");
            }
        }
        if ($doc->jenis_koreksi === 'kurangi_piutang') {
            $total = app(TaxCalculator::class)->calculate($this->taxInput($doc))['total'];
            if (Money::cmp($total, (string) $inv->sisa_tagihan) > 0) {
                throw PostingException::rule("Nilai retur {$total} melebihi sisa tagihan faktur {$inv->sisa_tagihan}. Ubah jenis koreksi menjadi kredit_pelanggan.");
            }
        }
    }

    public function taxInput(Model $doc): ?array
    {
        $inv = SalesInvoice::query()->findOrFail($doc->sales_invoice_id);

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
        $ledger = app(StockLedgerService::class);
        $out = [];
        foreach ($doc->lines as $l) {
            $item = $l->item_id ? $items[$l->item_id] : null;
            if ($item && $item->isBarang()) {
                $cost = $ledger->costOfOut('sales_invoice', (int) $doc->sales_invoice_id, (int) $item->getKey(), (int) $l->warehouse_id)
                    ?? throw PostingException::rule("HPP asal barang {$item->kode} pada faktur tidak ditemukan; retur tidak bisa menilai stok masuk.");
                $out[] = [
                    'item_id' => (int) $item->getKey(), 'warehouse_id' => (int) $l->warehouse_id, 'arah' => 'in',
                    'qty' => SalesInvoiceService::toBaseQty($item, $l->unit_id ? (int) $l->unit_id : null, (string) $l->qty),
                    'harga_satuan' => $cost,
                ];
            }
        }

        return $out;
    }

    public function ruleContext(Model $doc, ?array $taxes, StockMovementResult $stock): array
    {
        $items = Item::query()->whereIn('id', $doc->lines->pluck('item_id')->filter()->all())->get()->keyBy('id');
        $cats = ItemCategory::query()->whereIn('id', $items->pluck('category_id')->filter()->all())->get()->keyBy('id');
        $akun = fn (?Item $it, string $f) => $it?->{$f} ?: ($it?->category_id ? ($cats[$it->category_id]->{$f} ?? null) : null);

        $cust = Customer::query()->where('contact_id', $doc->contact_id)->first();
        $debit = [];
        $sumD = '0';
        foreach ($doc->lines->values() as $i => $l) {
            $debit[] = ['amount' => $taxes['lines'][$i]['dasar'], 'memo' => $l->deskripsi]; // akun bawaan aturan: retur_penjualan
            $sumD = Money::add($sumD, $taxes['lines'][$i]['dasar']);
        }
        foreach ($taxes['pajak'] as $kode => $p) {
            if (Money::cmp($p['pajak'], '0') <= 0) {
                continue;
            }
            $debit[] = $p['akun_penjualan_id']
                ? ['amount' => $p['pajak'], 'account_id' => (int) $p['akun_penjualan_id'], 'memo' => $kode]
                : ['amount' => $p['pajak'], 'account_key' => $p['jenis'] === 'ppnbm' ? 'utang_ppnbm' : 'ppn_keluaran', 'memo' => $kode];
            $sumD = Money::add($sumD, $p['pajak']);
        }
        $kredit = [['amount' => $taxes['total'], 'account_id' => $cust?->akun_piutang_override_id, 'contact_id' => (int) $doc->contact_id, 'memo' => $doc->memo]];

        $residual = Money::round(Money::sub($taxes['total'], $sumD)); // pembulatan rupiah: penyeimbang jurnal
        if (Money::cmp($residual, '0') > 0) {
            $debit[] = ['amount' => $residual, 'account_key' => 'pembulatan', 'memo' => 'Pembulatan'];
        } elseif (Money::cmp($residual, '0') < 0) {
            $kredit[] = ['amount' => Money::sub('0', $residual), 'account_key' => 'pembulatan', 'memo' => 'Pembulatan'];
        }

        $nilai = [];
        foreach ($stock->lines as $s) {
            $nilai[$s['item_id']] = Money::add($nilai[$s['item_id']] ?? '0', $s['nilai']);
        }
        $invD = [];
        $invK = [];
        foreach ($nilai as $itemId => $v) {
            $it = $items[$itemId];
            $invD[] = ['amount' => $v, 'account_id' => $akun($it, 'akun_persediaan_id'), 'memo' => $it->kode];
            $invK[] = ['amount' => $v, 'account_id' => $akun($it, 'akun_hpp_id'), 'memo' => $it->kode];
        }

        return ['lists' => ['debit' => $debit, 'kredit' => $kredit, 'inv_debit' => $invD, 'inv_kredit' => $invK], 'contact_id' => (int) $doc->contact_id];
    }

    public function markPosted(Model $doc, PostingResult $result, User $user): void
    {
        $t = $result->taxes;
        foreach ($doc->lines->values() as $i => $l) {
            $l->forceFill(['jumlah' => $t['lines'][$i]['netto'], 'qty_terpenuhi' => $l->qty, 'qty_sisa' => '0'])->save();
        }

        $inv = SalesInvoice::query()->lockForUpdate()->findOrFail($doc->sales_invoice_id);
        if ($doc->jenis_koreksi === 'kurangi_piutang') {
            if (Money::cmp($t['total'], (string) $inv->sisa_tagihan) > 0) {
                throw PostingException::rule("Nilai retur {$t['total']} melebihi sisa tagihan faktur {$inv->sisa_tagihan}.");
            }
            $sisa = Money::round(Money::sub((string) $inv->sisa_tagihan, $t['total']));
            $inv->forceFill([
                'sisa_tagihan' => $sisa,
                'status_pembayaran' => Money::isZero($sisa) ? 'lunas' : (Money::isZero((string) $inv->total_dibayar) ? 'belum' : 'sebagian'),
                'updated_by' => $user->getKey(),
            ])->save();
        } else {
            DB::table('customer_credits')->insert([
                'company_id' => $doc->company_id, 'contact_id' => $doc->contact_id, 'sales_return_id' => $doc->getKey(),
                'nominal' => $t['total'], 'sisa_kredit' => $t['total'],
                'created_by' => $user->getKey(), 'created_at' => now(), 'updated_by' => $user->getKey(), 'updated_at' => now(),
            ]);
        }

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

    /** Penghalang void: kredit pelanggan dari retur ini sudah dipakai (sisa_kredit < nominal). */
    public function blockers(Model $doc): array
    {
        if ($doc->jenis_koreksi !== 'kredit_pelanggan') {
            return [];
        }
        $used = DB::table('customer_credits')->where('company_id', $doc->company_id)->where('sales_return_id', $doc->getKey())
            ->whereColumn('sisa_kredit', '<', 'nominal')->first(['id']);

        return $used ? [['doc_type' => 'customer_credit', 'doc_id' => (int) $used->id, 'nomor' => 'Kredit pelanggan #' . $used->id]] : [];
    }

    /** Void: sisa tagihan faktur dikembalikan, atau kredit pelanggan dinolkan. */
    public function restoreSources(Model $doc): void
    {
        if ($doc->jenis_koreksi === 'kurangi_piutang') {
            $inv = SalesInvoice::query()->lockForUpdate()->findOrFail($doc->sales_invoice_id);
            $sisa = Money::round(Money::add((string) $inv->sisa_tagihan, (string) $doc->total));
            $inv->forceFill([
                'sisa_tagihan' => $sisa,
                'status_pembayaran' => Money::isZero((string) $inv->total_dibayar) ? 'belum' : (Money::isZero($sisa) ? 'lunas' : 'sebagian'),
            ])->save();
        } else {
            DB::table('customer_credits')->where('company_id', $doc->company_id)->where('sales_return_id', $doc->getKey())
                ->update(['sisa_kredit' => '0', 'updated_at' => now()]);
        }
    }

    public function markVoid(Model $doc, string $reason, User $user): void
    {
        $doc->forceFill([
            'status' => 'void', 'void_oleh' => $user->getKey(), 'void_pada' => now(), 'alasan_void' => $reason, 'updated_by' => $user->getKey(),
        ])->save();
    }

    public function eventPayload(Model $doc): array
    {
        return ['contact_id' => (int) $doc->contact_id, 'total' => (string) $doc->total, 'sales_invoice_id' => (int) $doc->sales_invoice_id];
    }

    public function journalMemo(Model $doc): ?string
    {
        return $doc->memo ?: $doc->alasan;
    }
}
