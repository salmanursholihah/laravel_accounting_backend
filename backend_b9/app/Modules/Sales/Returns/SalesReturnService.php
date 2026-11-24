<?php

namespace App\Modules\Sales\Returns;

use App\Models\User;
use App\Modules\Accounting\Approval\ApprovalService;
use App\Modules\Accounting\Periods\PeriodService;
use App\Modules\Accounting\Support\Money;
use App\Modules\Accounting\Tax\TaxCalculator;
use App\Modules\Platform\Audit\AuditLogger;
use App\Modules\Platform\Tenancy\CurrentCompany;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Models\SalesReturnLine;
use App\Modules\Sales\SalesException;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Draft Retur Penjualan (UC-35). Retur selalu merujuk SATU Faktur Penjualan Posted. Harga, diskon, pajak, satuan, dan gudang
 * tiap baris DIAMBIL dari baris faktur asal (klien hanya mengirim line_no faktur + qty), sehingga retur tidak bisa dipakai
 * mengubah nilai. Qty retur per baris dibatasi sisa yang belum diretur (posted + pending_approval).
 * Nomor, stok masuk (HPP asli faktur), dan jurnal terjadi saat Posting (SalesReturnPostingHandler), bukan di sini.
 */
class SalesReturnService
{
    public const DOC = 'sales_return';

    public function __construct(
        private CurrentCompany $current,
        private AuditLogger $audit,
        private PeriodService $periods,
        private TaxCalculator $taxes,
    ) {
    }

    public function rules(): array
    {
        return [
            'sales_invoice_id' => ['required', 'integer'],
            'tanggal' => ['required', 'date'],
            'jenis_koreksi' => ['required', 'in:kurangi_piutang,kredit_pelanggan'],
            'alasan' => ['required', 'string', 'max:500'],
            'memo' => ['nullable', 'string', 'max:500'],
            'version' => ['sometimes', 'integer', 'min:1'],
            'lines' => ['required', 'array', 'min:1', 'max:300'],
            'lines.*.line_no' => ['required', 'integer', 'min:1'],   // line_no baris pada faktur asal
            'lines.*.qty' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
        ];
    }

    public function find(int $id): SalesReturn
    {
        return SalesReturn::query()->with('lines')->find($id) ?? throw SalesException::notFound('Retur penjualan');
    }

    public function create(array $data, User $user): SalesReturn
    {
        [$header, $lines] = $this->prepare($data, null);

        return DB::transaction(function () use ($header, $lines, $user) {
            $doc = SalesReturn::create($header + ['status' => 'draft', 'version' => 1, 'created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
            $this->writeLines($doc, $lines);
            $this->audit->log(self::DOC, (int) $doc->getKey(), 'create', null, $this->snapshot($doc, $lines));

            return $doc->load('lines');
        });
    }

    public function update(int $id, array $data, User $user): SalesReturn
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $doc = SalesReturn::query()->lockForUpdate()->find($id) ?? throw SalesException::notFound('Retur penjualan');
            $doc = app(ApprovalService::class)->releaseIfPending($doc, self::DOC);
            if ($doc->status !== 'draft') {
                throw SalesException::notDraft((string) $doc->status);
            }
            if (isset($data['version']) && (int) $data['version'] !== (int) $doc->version) {
                throw SalesException::conflict();
            }
            [$header, $lines] = $this->prepare($data, (int) $doc->getKey());
            $before = $this->snapshot($doc->load('lines'));
            $doc->forceFill($header + ['version' => (int) $doc->version + 1, 'updated_by' => $user->getKey()])->save();
            SalesReturnLine::query()->where('sales_return_id', $doc->getKey())->delete();
            $this->writeLines($doc, $lines);
            $this->audit->log(self::DOC, (int) $doc->getKey(), 'update', $before, $this->snapshot($doc, $lines));

            return $doc->load('lines');
        });
    }

    public function delete(int $id): void
    {
        DB::transaction(function () use ($id) {
            $doc = SalesReturn::query()->lockForUpdate()->find($id) ?? throw SalesException::notFound('Retur penjualan');
            if ($doc->status !== 'draft') {
                throw SalesException::notDraft((string) $doc->status);
            }
            $this->audit->log(self::DOC, $id, 'delete', $this->snapshot($doc->load('lines')), null);
            SalesReturnLine::query()->where('sales_return_id', $id)->delete();
            $doc->delete();
        });
    }

    /** Baris faktur yang masih bisa diretur (untuk layar "pilih barang diretur"). */
    public function returnable(int $invoiceId): array
    {
        $inv = SalesInvoice::query()->with('lines')->find($invoiceId) ?? throw SalesException::notFound('Faktur penjualan');
        if ($inv->status !== 'posted') {
            throw new SalesException('Hanya faktur berstatus posted yang bisa diretur.', 'invoice_not_posted');
        }
        $out = [];
        foreach ($inv->lines as $l) {
            $sisa = Money::sub((string) $l->qty, self::returnedQty((int) $l->getKey(), null));
            $out[] = [
                'line_no' => (int) $l->line_no, 'source_line_id' => (int) $l->getKey(), 'item_id' => $l->item_id, 'account_id' => $l->account_id, 'deskripsi' => $l->deskripsi,
                'qty_faktur' => (string) $l->qty, 'qty_bisa_diretur' => Money::cmp($sisa, '0') > 0 ? $sisa : '0',
                'unit_id' => $l->unit_id, 'harga' => (string) $l->harga, 'diskon_persen' => (string) $l->diskon_persen, 'tax_code_id' => $l->tax_code_id,
            ];
        }

        return ['faktur' => ['id' => (int) $inv->id, 'nomor' => $inv->nomor, 'contact_id' => (int) $inv->contact_id, 'sisa_tagihan' => (string) $inv->sisa_tagihan], 'lines' => $out];
    }

    /** Qty yang sudah diretur pada satu baris faktur (retur posted + pending_approval), tanpa retur $excludeId. */
    public static function returnedQty(int $invoiceLineId, ?int $excludeId): string
    {
        $q = DB::table('sales_returns_lines as l')
            ->join('sales_returns as r', fn ($j) => $j->on('r.id', '=', 'l.sales_return_id')->on('r.company_id', '=', 'l.company_id'))
            ->where('l.source_line_id', $invoiceLineId)->whereIn('r.status', ['posted', 'pending_approval']);
        if ($excludeId !== null) {
            $q->where('r.id', '!=', $excludeId);
        }

        return Money::round((string) ($q->sum('l.qty') ?? '0'));
    }

    // ------------------------------------------------------------------------------------------- internal

    /** @return array{0: array, 1: list<array>} */
    private function prepare(array $data, ?int $selfId): array
    {
        $tanggal = Carbon::parse($data['tanggal'])->toDateString();
        $this->periods->assertPostable($tanggal);

        $inv = SalesInvoice::query()->with('lines')->find((int) $data['sales_invoice_id']) ?? throw SalesException::notFound('Faktur penjualan');
        if ($inv->status !== 'posted') {
            throw new SalesException('Hanya faktur berstatus posted yang bisa diretur.', 'invoice_not_posted');
        }
        if ($tanggal < $inv->tanggal->toDateString()) {
            throw new SalesException('Tanggal retur tidak boleh sebelum tanggal faktur.', 'return_before_invoice');
        }

        $byNo = $inv->lines->keyBy('line_no');
        $seen = [];
        $lines = [];
        foreach (array_values($data['lines'] ?? []) as $i => $r) {
            $n = $i + 1;
            $no = (int) $r['line_no'];
            if (isset($seen[$no])) {
                throw new SalesException("Baris {$n}: baris faktur #{$no} dipilih dua kali.", 'line_duplicate');
            }
            $seen[$no] = true;
            $src = $byNo[$no] ?? throw new SalesException("Baris {$n}: faktur tidak punya baris #{$no}.", 'source_line_missing');
            $qty = Money::round((string) $r['qty']);
            if (Money::cmp($qty, '0') <= 0) {
                throw new SalesException("Baris {$n}: qty harus lebih dari 0.", 'line_qty');
            }
            $sisa = Money::sub((string) $src->qty, self::returnedQty((int) $src->getKey(), $selfId));
            if (Money::cmp($qty, $sisa) > 0) {
                throw new SalesException("Baris {$n}: qty retur {$qty} melebihi sisa yang bisa diretur ({$sisa}) pada baris faktur #{$no}.", 'return_qty_exceeded');
            }
            $lines[] = [
                'line_no' => $n, 'source_line_id' => (int) $src->getKey(), 'item_id' => $src->item_id, 'account_id' => $src->account_id,
                'deskripsi' => $src->deskripsi, 'qty' => $qty, 'unit_id' => $src->unit_id, 'harga' => Money::round((string) $src->harga),
                'diskon_persen' => Money::round((string) $src->diskon_persen), 'tax_code_id' => $src->tax_code_id, 'jumlah' => '0',
                'warehouse_id' => $src->warehouse_id, 'qty_terpenuhi' => '0', 'qty_sisa' => '0',
            ];
        }

        // diskon header faktur dibagi proporsional terhadap nilai yang diretur
        $calcLines = fn () => array_map(fn ($l) => ['qty' => $l['qty'], 'harga' => $l['harga'], 'diskon_persen' => $l['diskon_persen'], 'tax_code_id' => $l['tax_code_id']], $lines);
        $base = ['tanggal' => $tanggal, 'harga_termasuk_pajak' => (bool) $inv->harga_termasuk_pajak, 'ongkir' => '0', 'lines' => $calcLines()];
        $diskonHeader = '0';
        if (Money::cmp((string) $inv->diskon, '0') > 0 && Money::cmp((string) $inv->subtotal, '0') > 0) {
            $c0 = $this->taxes->calculate($base + ['diskon_header' => '0']);
            $diskonHeader = Money::round(Money::div(Money::mul((string) $inv->diskon, $c0['subtotal']), (string) $inv->subtotal));
        }
        $calc = $this->taxes->calculate($base + ['diskon_header' => $diskonHeader]);
        foreach ($lines as $i => &$l) {
            $l['jumlah'] = $calc['lines'][$i]['netto'];
        }
        unset($l);
        if (Money::cmp($calc['total'], '0') <= 0) {
            throw new SalesException('Total retur harus lebih dari 0.', 'total_zero');
        }
        if ($data['jenis_koreksi'] === 'kurangi_piutang' && Money::cmp($calc['total'], (string) $inv->sisa_tagihan) > 0) {
            throw new SalesException("Nilai retur {$calc['total']} melebihi sisa tagihan faktur {$inv->sisa_tagihan}. Pilih jenis_koreksi 'kredit_pelanggan'.", 'return_exceeds_balance');
        }

        return [[
            'tanggal' => $tanggal, 'contact_id' => (int) $inv->contact_id, 'kode_mata_uang' => $this->current->company()->mata_uang_dasar, 'kurs' => '1',
            'subtotal' => $calc['subtotal'], 'diskon' => $calc['diskon_header'], 'dpp' => $calc['dpp'], 'total_pajak' => $calc['total_pajak'],
            'total' => $calc['total'], 'sales_invoice_id' => (int) $inv->getKey(), 'alasan' => $data['alasan'],
            'jenis_koreksi' => $data['jenis_koreksi'], 'memo' => $data['memo'] ?? null,
        ], $lines];
    }

    private function writeLines(SalesReturn $doc, array $lines): void
    {
        foreach ($lines as $l) {
            SalesReturnLine::query()->create($l + ['company_id' => $doc->company_id, 'sales_return_id' => $doc->getKey()]);
        }
    }

    private function snapshot(SalesReturn $doc, ?array $lines = null): array
    {
        return [
            'tanggal' => $doc->tanggal?->toDateString(), 'sales_invoice_id' => $doc->sales_invoice_id, 'jenis_koreksi' => $doc->jenis_koreksi,
            'total' => (string) $doc->total,
            'lines' => $lines ?? $doc->lines->map(fn ($l) => $l->only(['line_no', 'source_line_id', 'item_id', 'qty', 'harga']))->all(),
        ];
    }
}
