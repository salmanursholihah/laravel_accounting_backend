<?php

namespace App\Modules\Purchasing\Orders;

use App\Models\User;
use App\Modules\Accounting\ChartOfAccounts\Account;
use App\Modules\Accounting\DocumentLinks\DocumentLinkService;
use App\Modules\Accounting\Numbering\NumberingService;
use App\Modules\Accounting\PaymentTerms\PaymentTerm;
use App\Modules\Accounting\Periods\PeriodService;
use App\Modules\Accounting\Support\Money;
use App\Modules\Accounting\Tax\TaxCalculator;
use App\Modules\Accounting\Tax\TaxCode;
use App\Modules\Platform\Audit\AuditLogger;
use App\Modules\Platform\Tenancy\CurrentCompany;
use App\Modules\Purchasing\Invoices\PurchaseInvoiceService;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\PurchaseOrderLine;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\PurchasingException;
use App\Modules\Stock\Models\Item;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Pesanan Pembelian (UC-39). Tanpa stok dan tanpa jurnal. Status: draft -> open (nomor ALG-01 diberikan saat Open)
 * -> partial -> closed (otomatis saat semua barang diterima, atau Tutup manual) | canceled (hanya bila belum ada turunan aktif).
 * Harga PO dianggap belum termasuk pajak. qty dalam satuan baris (unit_id). Baris barang punya qty_sisa (belum diterima);
 * baris jasa/akun tidak diterima lewat Penerimaan Barang (qty_sisa 0).
 */
class PurchaseOrderService
{
    public const DOC = 'purchase_order';
    private const TIPE_AKUN = ['expense', 'cogs', 'other_expense'];

    public function __construct(
        private CurrentCompany $current,
        private AuditLogger $audit,
        private PeriodService $periods,
        private TaxCalculator $taxes,
        private NumberingService $numbering,
        private DocumentLinkService $links,
    ) {
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date'],
            'contact_id' => ['required', 'integer'],
            'tanggal_diharapkan' => ['nullable', 'date'],
            'payment_term_id' => ['nullable', 'integer'],
            'diskon' => ['sometimes', 'regex:/^\d+(\.\d{1,4})?$/'],
            'memo' => ['nullable', 'string', 'max:500'],
            'version' => ['sometimes', 'integer', 'min:1'],
            'lines' => ['required', 'array', 'min:1', 'max:300'],
            'lines.*.item_id' => ['nullable', 'integer'],
            'lines.*.account_id' => ['nullable', 'integer'],
            'lines.*.deskripsi' => ['nullable', 'string', 'max:500'],
            'lines.*.qty' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'lines.*.unit_id' => ['nullable', 'integer'],
            'lines.*.harga' => ['nullable', 'regex:/^\d+(\.\d{1,4})?$/'],
            'lines.*.diskon_persen' => ['nullable', 'regex:/^\d{1,3}(\.\d{1,4})?$/'],
            'lines.*.tax_code_id' => ['nullable', 'integer'],
            'lines.*.warehouse_id' => ['nullable', 'integer'],
        ];
    }

    public function find(int $id): PurchaseOrder
    {
        return PurchaseOrder::query()->with('lines')->find($id) ?? throw PurchasingException::notFound('Pesanan pembelian');
    }

    public function create(array $data, User $user): PurchaseOrder
    {
        return DB::transaction(function () use ($data, $user) {
            [$header, $lines] = $this->prepare($data);
            $doc = PurchaseOrder::create($header + ['status' => 'draft', 'version' => 1, 'created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
            $this->writeLines($doc, $lines);
            $this->audit->log(self::DOC, (int) $doc->getKey(), 'create', null, ['total' => $header['total'], 'lines' => count($lines)], null, null, (int) $user->getKey());

            return $doc->load('lines');
        });
    }

    public function update(int $id, array $data, User $user): PurchaseOrder
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $doc = PurchaseOrder::query()->lockForUpdate()->find($id) ?? throw PurchasingException::notFound('Pesanan pembelian');
            $this->assertDraft($doc);
            if (isset($data['version']) && (int) $data['version'] !== (int) $doc->version) {
                throw PurchasingException::conflict();
            }
            [$header, $lines] = $this->prepare($data);
            $doc->forceFill($header + ['version' => (int) $doc->version + 1, 'updated_by' => $user->getKey()])->save();
            PurchaseOrderLine::query()->where('purchase_order_id', $doc->getKey())->delete();
            $this->writeLines($doc, $lines);
            $this->audit->log(self::DOC, (int) $doc->getKey(), 'update', null, ['total' => $header['total'], 'lines' => count($lines)], null, null, (int) $user->getKey());

            return $doc->load('lines');
        });
    }

    public function delete(int $id, User $user): void
    {
        DB::transaction(function () use ($id, $user) {
            $doc = PurchaseOrder::query()->lockForUpdate()->find($id) ?? throw PurchasingException::notFound('Pesanan pembelian');
            $this->assertDraft($doc);
            $this->audit->log(self::DOC, $id, 'delete', $doc->getAttributes(), null, null, null, (int) $user->getKey());
            PurchaseOrderLine::query()->where('purchase_order_id', $id)->delete();
            $doc->delete();
        });
    }

    /** Draft -> Open: nomor diberikan di sini (ALG-01, dalam transaksi). */
    public function open(int $id, User $user): PurchaseOrder
    {
        return DB::transaction(function () use ($id, $user) {
            $doc = PurchaseOrder::query()->lockForUpdate()->find($id) ?? throw PurchasingException::notFound('Pesanan pembelian');
            $this->assertDraft($doc);
            $this->periods->assertPostable($doc->tanggal->toDateString());
            $nomor = $this->numbering->next(self::DOC, $doc->tanggal->toDateString());
            $doc->forceFill(['nomor' => $nomor, 'status' => 'open', 'updated_by' => $user->getKey()])->save();
            $this->audit->log(self::DOC, $id, 'open', ['status' => 'draft'], ['status' => 'open', 'nomor' => $nomor], null, null, (int) $user->getKey());

            return $doc->load('lines');
        });
    }

    /** Batalkan PO Open/Partial; ditolak bila ada Penerimaan atau Uang Muka aktif. */
    public function cancel(int $id, string $alasan, User $user): PurchaseOrder
    {
        return DB::transaction(function () use ($id, $alasan, $user) {
            $doc = PurchaseOrder::query()->lockForUpdate()->find($id) ?? throw PurchasingException::notFound('Pesanan pembelian');
            if (! in_array($doc->status, ['open', 'partial'], true)) {
                throw new PurchasingException("PO berstatus {$doc->status} tidak bisa dibatalkan.", 'po_not_cancelable');
            }
            $this->assertNoActiveChildren($doc);
            $doc->forceFill(['status' => 'canceled', 'alasan_batal' => $alasan, 'version' => (int) $doc->version + 1, 'updated_by' => $user->getKey()])->save();
            $this->audit->log(self::DOC, $id, 'cancel', ['status' => $sebelum], ['status' => 'canceled'], $alasan, null, (int) $user->getKey());

            return $doc->load('lines');
        });
    }

    /** Tutup manual PO Open/Partial (sisa tidak akan diterima). */
    public function close(int $id, User $user): PurchaseOrder
    {
        return DB::transaction(function () use ($id, $user) {
            $doc = PurchaseOrder::query()->lockForUpdate()->find($id) ?? throw PurchasingException::notFound('Pesanan pembelian');
            if (! in_array($doc->status, ['open', 'partial'], true)) {
                throw new PurchasingException("PO berstatus {$doc->status} tidak bisa ditutup.", 'po_not_closable');
            }
            $sebelum = $doc->status;
            $doc->forceFill(['status' => 'closed', 'version' => (int) $doc->version + 1, 'updated_by' => $user->getKey()])->save();
            $this->audit->log(self::DOC, $id, 'close', ['status' => $sebelum], ['status' => 'closed'], null, null, (int) $user->getKey());

            return $doc->load('lines');
        });
    }

    /** Dipakai Penerimaan Barang: status PO dari qty baris barang. Panggil dengan baris PO sudah dikunci. */
    public static function refreshStatus(PurchaseOrder $po): void
    {
        $lines = PurchaseOrderLine::query()->where('purchase_order_id', $po->getKey())->whereNotNull('item_id')->get()
            ->filter(fn ($l) => Money::cmp((string) $l->qty_diterima, '0') > 0 || Money::cmp((string) $l->qty_sisa, '0') > 0);
        $diterima = $lines->contains(fn ($l) => Money::cmp((string) $l->qty_diterima, '0') > 0);
        $sisa = $lines->contains(fn ($l) => Money::cmp((string) $l->qty_sisa, '0') > 0);
        $status = ! $diterima ? 'open' : ($sisa ? 'partial' : 'closed');
        if ($po->status !== $status && in_array($po->status, ['open', 'partial', 'closed'], true)) {
            $po->forceFill(['status' => $status])->save();
        }
    }

    // ------------------------------------------------------------------------------------------- internal

    private function assertDraft(PurchaseOrder $doc): void
    {
        if ($doc->status !== 'draft') {
            throw PurchasingException::notDraft((string) $doc->status);
        }
    }

    private function assertNoActiveChildren(PurchaseOrder $doc): void
    {
        $kids = $this->links->activeDescendants(self::DOC, (int) $doc->getKey());
        if ($kids !== []) {
            $nomor = implode(', ', array_map(fn ($k) => $k['nomor'] ?? $k['doc_type'], $kids));
            throw new PurchasingException("PO punya dokumen turunan aktif ({$nomor}). Void dokumen itu dulu.", 'po_has_children');
        }
    }

    /** @return array{0: array, 1: list<array>} */
    private function prepare(array $data): array
    {
        $tanggal = Carbon::parse($data['tanggal'])->toDateString();
        $cid = $this->current->id();

        $sup = Supplier::query()->where('contact_id', (int) ($data['contact_id'] ?? 0))->first()
            ?? throw new PurchasingException('Pemasok tidak ditemukan.', 'supplier_not_found');
        if (! DB::table('contacts')->where('company_id', $cid)->where('id', $sup->contact_id)->where('is_aktif', true)->exists()) {
            throw new PurchasingException('Pemasok nonaktif tidak bisa dipakai transaksi.', 'supplier_inactive');
        }
        $diharapkan = ! empty($data['tanggal_diharapkan']) ? Carbon::parse($data['tanggal_diharapkan'])->toDateString() : null;
        if ($diharapkan !== null && $diharapkan < $tanggal) {
            throw new PurchasingException('Tanggal diharapkan tidak boleh lebih awal dari tanggal PO.', 'date_expected');
        }
        $termId = $data['payment_term_id'] ?? $sup->payment_term_id;
        if ($termId !== null) {
            PaymentTerm::query()->where('is_aktif', true)->find($termId) ?? throw PurchasingException::notFound('Syarat pembayaran');
        }

        $lines = $this->prepareLines($data['lines'] ?? []);
        $calc = $this->taxes->calculate([
            'tanggal' => $tanggal, 'harga_termasuk_pajak' => false, 'diskon_header' => Money::round((string) ($data['diskon'] ?? '0')), 'ongkir' => '0',
            'lines' => array_map(fn ($l) => ['qty' => $l['qty'], 'harga' => $l['harga'], 'diskon_persen' => $l['diskon_persen'], 'tax_code_id' => $l['tax_code_id']], $lines),
        ]);
        foreach ($lines as $i => &$l) {
            $l['jumlah'] = $calc['lines'][$i]['netto'];
        }
        unset($l);
        if (Money::cmp($calc['total'], '0') <= 0) {
            throw new PurchasingException('Total PO harus lebih dari 0.', 'total_zero');
        }

        return [[
            'tanggal' => $tanggal, 'contact_id' => (int) $sup->contact_id, 'kode_mata_uang' => $this->current->company()->mata_uang_dasar, 'kurs' => '1',
            'subtotal' => $calc['subtotal'], 'diskon' => $calc['diskon_header'], 'dpp' => $calc['dpp'], 'total_pajak' => $calc['total_pajak'], 'total' => $calc['total'],
            'tanggal_diharapkan' => $diharapkan, 'payment_term_id' => $termId, 'memo' => $data['memo'] ?? null,
        ], $lines];
    }

    private function prepareLines(array $raw): array
    {
        $defaultWh = DB::table('warehouses')->where('company_id', $this->current->id())->where('is_default', true)->where('is_aktif', true)->value('id');
        $out = [];
        foreach (array_values($raw) as $i => $l) {
            $n = $i + 1;
            $item = null;
            if (! empty($l['item_id'])) {
                $item = Item::query()->find((int) $l['item_id']) ?? throw new PurchasingException("Baris {$n}: barang tidak ditemukan.", 'item_not_found');
                if (! $item->is_aktif) {
                    throw new PurchasingException("Baris {$n}: barang {$item->kode} nonaktif.", 'item_inactive');
                }
            } elseif (empty($l['account_id'])) {
                throw new PurchasingException("Baris {$n}: isi barang/jasa atau akun beban.", 'line_target');
            }

            $accountId = null;
            if (! empty($l['account_id'])) {
                $a = Account::query()->find((int) $l['account_id']) ?? throw new PurchasingException("Baris {$n}: akun tidak ditemukan.", 'account_not_found');
                $okTipe = in_array($a->tipe, self::TIPE_AKUN, true) || ($a->tipe === 'asset' && $a->sub_tipe === 'fixed_asset');
                if (! $okTipe || ! $a->isPostable() || ($item && $item->isBarang())) {
                    throw new PurchasingException("Baris {$n}: akun {$a->kode} tidak bisa dipakai di baris ini.", 'account_invalid');
                }
                $accountId = (int) $a->getKey();
            }

            $qty = Money::round((string) ($l['qty'] ?? '0'));
            if (Money::cmp($qty, '0') <= 0) {
                throw new PurchasingException("Baris {$n}: qty harus lebih dari 0.", 'line_qty');
            }
            $harga = isset($l['harga']) && $l['harga'] !== '' ? Money::round((string) $l['harga']) : ($item ? Money::round((string) $item->harga_beli_standar) : null);
            if ($harga === null) {
                throw new PurchasingException("Baris {$n}: harga wajib diisi.", 'line_price');
            }

            $unitId = isset($l['unit_id']) ? (int) $l['unit_id'] : null;
            $warehouseId = null;
            $barang = $item && $item->isBarang();
            if ($barang) {
                $warehouseId = (int) ($l['warehouse_id'] ?? $defaultWh ?? 0);
                $wh = DB::table('warehouses')->where('company_id', $this->current->id())->where('id', $warehouseId)->first();
                if (! $wh || ! $wh->is_aktif) {
                    throw new PurchasingException("Baris {$n}: gudang tidak ditemukan atau nonaktif.", 'warehouse_invalid');
                }
                PurchaseInvoiceService::toBaseQty($item, $unitId, $qty); // validasi konversi satuan lebih awal
            }

            $taxId = array_key_exists('tax_code_id', $l) ? $l['tax_code_id'] : $item?->tax_code_beli_id;
            if ($taxId !== null) {
                $tax = TaxCode::query()->find((int) $taxId) ?? throw new PurchasingException("Baris {$n}: kode pajak tidak ditemukan.", 'tax_not_found');
                if (! in_array($tax->jenis, ['ppn', 'ppnbm'], true)) {
                    throw new PurchasingException("Baris {$n}: kode pajak {$tax->kode} belum didukung.", 'tax_kind_unsupported');
                }
            }

            $out[] = [
                'line_no' => $n, 'item_id' => $item?->getKey(), 'account_id' => $accountId, 'deskripsi' => $l['deskripsi'] ?? $item?->nama,
                'qty' => $qty, 'unit_id' => $unitId, 'harga' => $harga, 'diskon_persen' => Money::round((string) ($l['diskon_persen'] ?? '0')),
                'tax_code_id' => $taxId !== null ? (int) $taxId : null, 'jumlah' => '0', 'warehouse_id' => $warehouseId,
                'qty_terpenuhi' => '0', 'qty_sisa' => $barang ? $qty : '0', 'qty_diterima' => '0', 'qty_ditagih' => '0',
            ];
        }
        if ($out === []) {
            throw new PurchasingException('PO harus punya minimal satu baris.', 'no_lines');
        }

        return $out;
    }

    private function writeLines(PurchaseOrder $doc, array $lines): void
    {
        foreach ($lines as $l) {
            PurchaseOrderLine::query()->create($l + ['company_id' => $doc->company_id, 'purchase_order_id' => $doc->getKey()]);
        }
    }
}
