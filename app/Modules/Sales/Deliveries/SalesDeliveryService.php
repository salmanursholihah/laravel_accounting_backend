<?php

namespace App\Modules\Sales\Deliveries;

use App\Models\User;
use App\Modules\Accounting\Periods\PeriodService;
use App\Modules\Accounting\Support\Money;
use App\Modules\Platform\Audit\AuditLogger;
use App\Modules\Platform\Tenancy\CurrentCompany;
use App\Modules\Sales\Invoices\SalesInvoiceService;
use App\Modules\Sales\Models\SalesDelivery;
use App\Modules\Sales\Models\SalesDeliveryLine;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Modules\Sales\SalesException;
use App\Modules\Stock\Models\Item;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Draft Pengiriman Pesanan (UC-31), hanya dari Pesanan Open/Partial. Klien mengirim so_line_no + qty (satuan baris Pesanan);
 * harga/diskon/pajak/satuan diambil dari Pesanan sehingga nilai tidak bisa diubah. Qty <= sisa Pesanan (dicek saat draft dan
 * dicek ulang saat posting dengan baris Pesanan terkunci). Stok keluar (HPP rata-rata) + jurnal terjadi saat Posting.
 * Gudang: baris -> header gudang_asal_id -> gudang baris Pesanan. Toleransi lebih-kirim (Preferensi) belum didukung.
 */
class SalesDeliveryService
{
    public const DOC = 'sales_delivery';

    public function __construct(private CurrentCompany $current, private AuditLogger $audit, private PeriodService $periods)
    {
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date'],
            'sales_order_id' => ['required', 'integer'],
            'gudang_asal_id' => ['nullable', 'integer'],
            'shipping_method_id' => ['nullable', 'integer'],
            'no_resi' => ['nullable', 'string', 'max:80'],
            'memo' => ['nullable', 'string', 'max:500'],
            'version' => ['sometimes', 'integer', 'min:1'],
            'lines' => ['required', 'array', 'min:1', 'max:300'],
            'lines.*.so_line_no' => ['required', 'integer', 'min:1'],
            'lines.*.qty' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'lines.*.warehouse_id' => ['nullable', 'integer'],
            'lines.*.deskripsi' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function find(int $id): SalesDelivery
    {
        return SalesDelivery::query()->with('lines')->find($id) ?? throw SalesException::notFound('Pengiriman pesanan');
    }

    /** Baris Pesanan yang masih punya sisa kirim. */
    public function deliverable(int $soId): array
    {
        $so = SalesOrder::query()->find($soId) ?? throw SalesException::notFound('Pesanan penjualan');
        $lines = SalesOrderLine::query()->where('sales_order_id', $soId)->where('qty_sisa', '>', 0)->orderBy('line_no')->get();
        $items = Item::query()->whereIn('id', $lines->pluck('item_id')->filter()->all())->get()->keyBy('id');

        return [
            'sales_order_id' => (int) $so->id, 'nomor' => $so->nomor, 'status' => $so->status, 'contact_id' => (int) $so->contact_id,
            'lines' => $lines->map(fn ($l) => [
                'so_line_no' => (int) $l->line_no, 'item_id' => (int) $l->item_id, 'kode' => $items[$l->item_id]->kode ?? null, 'deskripsi' => $l->deskripsi,
                'unit_id' => $l->unit_id, 'qty_pesanan' => (string) $l->qty, 'qty_dikirim' => (string) $l->qty_dikirim, 'qty_sisa' => (string) $l->qty_sisa, 'warehouse_id' => $l->warehouse_id,
            ])->values()->all(),
        ];
    }

    public function create(array $data, User $user): SalesDelivery
    {
        return DB::transaction(function () use ($data, $user) {
            [$header, $lines] = $this->prepare($data);
            $doc = SalesDelivery::create($header + ['status' => 'draft', 'version' => 1, 'created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
            $this->writeLines($doc, $lines);
            $this->audit->log(self::DOC, (int) $doc->getKey(), 'create', null, $header + ['lines' => $lines], null, null, (int) $user->getKey());

            return $doc->load('lines');
        });
    }

    public function update(int $id, array $data, User $user): SalesDelivery
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $doc = SalesDelivery::query()->lockForUpdate()->find($id) ?? throw SalesException::notFound('Pengiriman pesanan');
            if ($doc->status !== 'draft') {
                throw SalesException::notDraft((string) $doc->status);
            }
            if (isset($data['version']) && (int) $data['version'] !== (int) $doc->version) {
                throw SalesException::conflict();
            }
            if ((int) $data['sales_order_id'] !== (int) $doc->sales_order_id) {
                throw new SalesException('Pesanan tidak bisa diganti. Hapus draf lalu buat baru.', 'so_locked');
            }
            [$header, $lines] = $this->prepare($data);
            $doc->forceFill($header + ['version' => (int) $doc->version + 1, 'updated_by' => $user->getKey()])->save();
            SalesDeliveryLine::query()->where('sales_delivery_id', $doc->getKey())->delete();
            $this->writeLines($doc, $lines);
            $this->audit->log(self::DOC, (int) $doc->getKey(), 'update', null, $header + ['lines' => $lines], null, null, (int) $user->getKey());

            return $doc->load('lines');
        });
    }

    public function delete(int $id, User $user): void
    {
        DB::transaction(function () use ($id, $user) {
            $doc = SalesDelivery::query()->lockForUpdate()->find($id) ?? throw SalesException::notFound('Pengiriman pesanan');
            if ($doc->status !== 'draft') {
                throw SalesException::notDraft((string) $doc->status);
            }
            $this->audit->log(self::DOC, $id, 'delete', $doc->getAttributes(), null, null, null, (int) $user->getKey());
            SalesDeliveryLine::query()->where('sales_delivery_id', $id)->delete();
            $doc->delete();
        });
    }

    /** Nilai penjualan (informasi) untuk qty yang dikirim dari satu baris Pesanan; dasar tagihan di B6b. */
    public static function valueOf(SalesOrderLine $sl, string $qty): string
    {
        if (Money::isZero((string) $sl->qty)) {
            return '0';
        }

        return Money::round(Money::div(Money::mul((string) $sl->jumlah, $qty), (string) $sl->qty));
    }

    /** @return array{0: array, 1: list<array>} */
    private function prepare(array $d): array
    {
        $tanggal = Carbon::parse($d['tanggal'])->toDateString();
        $this->periods->assertPostable($tanggal);
        $cid = $this->current->id();

        $so = SalesOrder::query()->lockForUpdate()->find((int) $d['sales_order_id']) ?? throw SalesException::notFound('Pesanan penjualan');
        if (! in_array($so->status, ['open', 'partial'], true)) {
            throw new SalesException("Pesanan {$so->nomor} berstatus {$so->status}; pengiriman hanya dari Pesanan Open atau Partial.", 'so_not_open');
        }
        if ($tanggal < $so->tanggal->toDateString()) {
            throw new SalesException('Tanggal pengiriman tidak boleh lebih awal dari tanggal pesanan.', 'date_before_so');
        }
        $headerWh = isset($d['gudang_asal_id']) ? (int) $d['gudang_asal_id'] : null;
        if (! empty($d['shipping_method_id']) && ! DB::table('shipping_methods')->where('company_id', $cid)->where('id', (int) $d['shipping_method_id'])->exists()) {
            throw SalesException::notFound('Metode pengiriman');
        }

        $soLines = SalesOrderLine::query()->where('sales_order_id', $so->getKey())->get()->keyBy('line_no');
        $items = Item::query()->whereIn('id', $soLines->pluck('item_id')->filter()->all())->get()->keyBy('id');

        $lines = [];
        $seen = [];
        foreach (array_values($d['lines'] ?? []) as $i => $l) {
            $n = $i + 1;
            $sl = $soLines->get((int) $l['so_line_no']) ?? throw new SalesException("Baris {$n}: baris pesanan #{$l['so_line_no']} tidak ada.", 'so_line_not_found');
            $item = $sl->item_id ? $items[$sl->item_id] : null;
            if (! $item || ! $item->isBarang()) {
                throw new SalesException("Baris {$n}: baris pesanan #{$sl->line_no} bukan barang persediaan.", 'not_stock_line');
            }
            if (isset($seen[$sl->line_no])) {
                throw new SalesException("Baris {$n}: baris pesanan #{$sl->line_no} dobel.", 'duplicate_line');
            }
            $seen[$sl->line_no] = true;

            $qty = Money::round((string) $l['qty']);
            if (Money::cmp($qty, '0') <= 0) {
                throw new SalesException("Baris {$n}: qty harus lebih dari 0.", 'line_qty');
            }
            if (Money::cmp($qty, (string) $sl->qty_sisa) > 0) {
                throw new SalesException("Baris {$n}: qty {$qty} melebihi sisa pesanan {$sl->qty_sisa}.", 'qty_exceeds_so');
            }
            SalesInvoiceService::toBaseQty($item, $sl->unit_id ? (int) $sl->unit_id : null, $qty);

            $whId = (int) ($l['warehouse_id'] ?? $headerWh ?? $sl->warehouse_id ?? 0);
            $wh = DB::table('warehouses')->where('company_id', $cid)->where('id', $whId)->first();
            if (! $wh || ! $wh->is_aktif) {
                throw new SalesException("Baris {$n}: gudang tidak ditemukan atau nonaktif.", 'warehouse_invalid');
            }

            $lines[] = [
                'line_no' => $n, 'so_line_id' => (int) $sl->getKey(), 'item_id' => (int) $item->getKey(), 'deskripsi' => $l['deskripsi'] ?? $sl->deskripsi,
                'qty' => $qty, 'unit_id' => $sl->unit_id, 'harga' => (string) $sl->harga, 'diskon_persen' => (string) $sl->diskon_persen,
                'tax_code_id' => $sl->tax_code_id, 'jumlah' => self::valueOf($sl, $qty), 'warehouse_id' => $whId, 'qty_terpenuhi' => '0', 'qty_sisa' => '0',
            ];
        }
        if ($lines === []) {
            throw new SalesException('Pengiriman harus punya minimal satu baris.', 'no_lines');
        }

        return [[
            'tanggal' => $tanggal, 'contact_id' => (int) $so->contact_id, 'kode_mata_uang' => $so->kode_mata_uang, 'kurs' => $so->kurs,
            'sales_order_id' => (int) $so->getKey(), 'gudang_asal_id' => $headerWh, 'shipping_method_id' => $d['shipping_method_id'] ?? null,
            'no_resi' => $d['no_resi'] ?? null, 'memo' => $d['memo'] ?? null,
        ], $lines];
    }

    private function writeLines(SalesDelivery $doc, array $lines): void
    {
        foreach ($lines as $l) {
            SalesDeliveryLine::query()->create($l + ['company_id' => $doc->company_id, 'sales_delivery_id' => $doc->getKey()]);
        }
    }
}
