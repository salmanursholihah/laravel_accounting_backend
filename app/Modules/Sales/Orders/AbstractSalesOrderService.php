<?php

namespace App\Modules\Sales\Orders;

use App\Models\User;
use App\Modules\Accounting\ChartOfAccounts\Account;
use App\Modules\Accounting\DocumentLinks\DocumentLinkService;
use App\Modules\Accounting\Numbering\NumberingService;
use App\Modules\Accounting\Periods\PeriodService;
use App\Modules\Accounting\Support\Money;
use App\Modules\Accounting\Tax\TaxCalculator;
use App\Modules\Accounting\Tax\TaxCode;
use App\Modules\Platform\Audit\AuditLogger;
use App\Modules\Platform\Tenancy\CurrentCompany;
use App\Modules\Sales\Invoices\SalesInvoiceService;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\SalesException;
use App\Modules\Stock\Models\Item;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Dasar Penawaran dan Pesanan Penjualan (UC-29, UC-30): dokumen non-akuntansi, tanpa stok dan tanpa jurnal.
 * Status: draft -> open (nomor ALG-01 diberikan saat Open) -> partial/closed | canceled. Harga dianggap belum termasuk pajak.
 * Hak ubah harga/diskon belum ditegakkan di sini (ditegakkan saat Faktur dibuat dari Pesanan).
 */
abstract class AbstractSalesOrderService
{
    public function __construct(
        protected CurrentCompany $current,
        protected AuditLogger $audit,
        protected PeriodService $periods,
        protected TaxCalculator $taxes,
        protected NumberingService $numbering,
        protected DocumentLinkService $links,
    ) {
    }

    abstract public function doc(): string;

    /** @return class-string<Model> */
    abstract protected function headerClass(): string;

    /** @return class-string<Model> */
    abstract protected function lineClass(): string;

    abstract protected function fk(): string;

    abstract protected function label(): string;

    /** Kolom header khusus dokumen (setelah validasi). */
    abstract protected function extraHeader(array $data, string $tanggal, Customer $cust): array;

    abstract protected function extraRules(): array;

    /** Baris barang punya qty_sisa (belum dikirim) hanya pada Pesanan. */
    protected function tracksRemaining(): bool
    {
        return false;
    }

    public function rules(): array
    {
        return $this->extraRules() + [
            'tanggal' => ['required', 'date'],
            'contact_id' => ['required', 'integer'],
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

    public function find(int $id): Model
    {
        return $this->headerClass()::query()->with('lines')->find($id) ?? throw SalesException::notFound($this->label());
    }

    public function create(array $data, User $user): Model
    {
        return DB::transaction(function () use ($data, $user) {
            [$header, $lines] = $this->prepare($data);
            $doc = $this->headerClass()::create($header + ['status' => 'draft', 'version' => 1, 'created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
            $this->writeLines($doc, $lines);
            $this->audit->log($this->doc(), (int) $doc->getKey(), 'create', null, ['total' => $header['total'], 'lines' => count($lines)], null, null, (int) $user->getKey());

            return $doc->load('lines');
        });
    }

    public function update(int $id, array $data, User $user): Model
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $doc = $this->lock($id);
            $this->assertDraft($doc);
            if (isset($data['version']) && (int) $data['version'] !== (int) $doc->version) {
                throw SalesException::conflict();
            }
            [$header, $lines] = $this->prepare($data);
            $doc->forceFill($header + ['version' => (int) $doc->version + 1, 'updated_by' => $user->getKey()])->save();
            $this->lineClass()::query()->where($this->fk(), $doc->getKey())->delete();
            $this->writeLines($doc, $lines);
            $this->audit->log($this->doc(), (int) $doc->getKey(), 'update', null, ['total' => $header['total'], 'lines' => count($lines)], null, null, (int) $user->getKey());

            return $doc->load('lines');
        });
    }

    public function delete(int $id, User $user): void
    {
        DB::transaction(function () use ($id, $user) {
            $doc = $this->lock($id);
            $this->assertDraft($doc);
            $this->audit->log($this->doc(), $id, 'delete', $doc->getAttributes(), null, null, null, (int) $user->getKey());
            $this->lineClass()::query()->where($this->fk(), $id)->delete();
            $doc->delete();
        });
    }

    /** Draft -> Open: nomor diberikan di sini (ALG-01, dalam transaksi). */
    public function open(int $id, User $user): Model
    {
        return DB::transaction(function () use ($id, $user) {
            $doc = $this->lock($id);
            $this->assertDraft($doc);
            $tgl = $doc->tanggal->toDateString();
            $this->periods->assertPostable($tgl);
            $nomor = $this->numbering->next($this->doc(), $tgl);
            $doc->forceFill(['nomor' => $nomor, 'status' => 'open', 'updated_by' => $user->getKey()])->save();
            $this->afterOpen($doc);
            $this->audit->log($this->doc(), $id, 'open', ['status' => 'draft'], ['status' => 'open', 'nomor' => $nomor], null, null, (int) $user->getKey());

            return $doc->load('lines');
        });
    }

    /** Batalkan dokumen Open/Partial; ditolak bila ada turunan aktif. */
    public function cancel(int $id, string $alasan, User $user): Model
    {
        return DB::transaction(function () use ($id, $alasan, $user) {
            $doc = $this->lock($id);
            if (! in_array($doc->status, ['open', 'partial'], true)) {
                throw new SalesException("{$this->label()} berstatus {$doc->status} tidak bisa dibatalkan.", 'not_cancelable');
            }
            $this->assertNoActiveChildren($doc);
            $sebelum = $doc->status;
            $doc->forceFill(['status' => 'canceled', 'alasan_batal' => $alasan, 'version' => (int) $doc->version + 1, 'updated_by' => $user->getKey()])->save();
            $this->afterCancel($doc);
            $this->audit->log($this->doc(), $id, 'cancel', ['status' => $sebelum], ['status' => 'canceled'], $alasan, null, (int) $user->getKey());

            return $doc->load('lines');
        });
    }

    /** Tutup manual (sisa tidak akan dipenuhi). */
    public function close(int $id, User $user): Model
    {
        return DB::transaction(function () use ($id, $user) {
            $doc = $this->lock($id);
            if (! in_array($doc->status, ['open', 'partial'], true)) {
                throw new SalesException("{$this->label()} berstatus {$doc->status} tidak bisa ditutup.", 'not_closable');
            }
            $sebelum = $doc->status;
            $doc->forceFill(['status' => 'closed', 'version' => (int) $doc->version + 1, 'updated_by' => $user->getKey()])->save();
            $this->audit->log($this->doc(), $id, 'close', ['status' => $sebelum], ['status' => 'closed'], null, null, (int) $user->getKey());

            return $doc->load('lines');
        });
    }

    protected function afterOpen(Model $doc): void
    {
    }

    protected function afterCancel(Model $doc): void
    {
    }

    protected function lock(int $id): Model
    {
        return $this->headerClass()::query()->lockForUpdate()->find($id) ?? throw SalesException::notFound($this->label());
    }

    protected function assertDraft(Model $doc): void
    {
        if ($doc->status !== 'draft') {
            throw SalesException::notDraft((string) $doc->status);
        }
    }

    protected function assertNoActiveChildren(Model $doc): void
    {
        $kids = $this->links->activeDescendants($this->doc(), (int) $doc->getKey());
        if ($kids !== []) {
            $nomor = implode(', ', array_map(fn ($k) => $k['nomor'] ?? $k['doc_type'], $kids));
            throw new SalesException("{$this->label()} punya dokumen turunan aktif ({$nomor}). Void dokumen itu dulu.", 'has_children');
        }
    }

    /** @return array{0: array, 1: list<array>} */
    protected function prepare(array $data): array
    {
        $tanggal = Carbon::parse($data['tanggal'])->toDateString();
        $cid = $this->current->id();

        $cust = Customer::query()->where('contact_id', (int) ($data['contact_id'] ?? 0))->first()
            ?? throw new SalesException('Pelanggan tidak ditemukan.', 'customer_not_found');
        if (! DB::table('contacts')->where('company_id', $cid)->where('id', $cust->contact_id)->where('is_aktif', true)->exists()) {
            throw new SalesException('Pelanggan nonaktif tidak bisa dipakai transaksi.', 'customer_inactive');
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
            throw new SalesException("Total {$this->label()} harus lebih dari 0.", 'total_zero');
        }

        return [[
            'tanggal' => $tanggal, 'contact_id' => (int) $cust->contact_id, 'kode_mata_uang' => $this->current->company()->mata_uang_dasar, 'kurs' => '1',
            'subtotal' => $calc['subtotal'], 'diskon' => $calc['diskon_header'], 'dpp' => $calc['dpp'], 'total_pajak' => $calc['total_pajak'], 'total' => $calc['total'],
            'memo' => $data['memo'] ?? null,
        ] + $this->extraHeader($data, $tanggal, $cust), $lines];
    }

    protected function prepareLines(array $raw): array
    {
        $defaultWh = DB::table('warehouses')->where('company_id', $this->current->id())->where('is_default', true)->where('is_aktif', true)->value('id');
        $out = [];
        foreach (array_values($raw) as $i => $l) {
            $n = $i + 1;
            $item = null;
            if (! empty($l['item_id'])) {
                $item = Item::query()->find((int) $l['item_id']) ?? throw new SalesException("Baris {$n}: barang tidak ditemukan.", 'item_not_found');
                if (! $item->is_aktif) {
                    throw new SalesException("Baris {$n}: barang {$item->kode} nonaktif.", 'item_inactive');
                }
            } elseif (empty($l['account_id'])) {
                throw new SalesException("Baris {$n}: isi barang/jasa atau akun pendapatan.", 'line_target');
            }

            $accountId = null;
            if (! empty($l['account_id'])) {
                $a = Account::query()->find((int) $l['account_id']) ?? throw new SalesException("Baris {$n}: akun tidak ditemukan.", 'account_not_found');
                if ($a->tipe !== 'revenue' || ! $a->isPostable() || $item) {
                    throw new SalesException("Baris {$n}: akun {$a->kode} tidak bisa dipakai di baris ini.", 'account_invalid');
                }
                $accountId = (int) $a->getKey();
            }

            $qty = Money::round((string) ($l['qty'] ?? '0'));
            if (Money::cmp($qty, '0') <= 0) {
                throw new SalesException("Baris {$n}: qty harus lebih dari 0.", 'line_qty');
            }
            $harga = isset($l['harga']) && $l['harga'] !== '' ? Money::round((string) $l['harga']) : ($item ? Money::round((string) $item->harga_jual) : null);
            if ($harga === null) {
                throw new SalesException("Baris {$n}: harga wajib diisi.", 'line_price');
            }

            $unitId = isset($l['unit_id']) ? (int) $l['unit_id'] : null;
            $warehouseId = null;
            $barang = $item && $item->isBarang();
            if ($barang) {
                $warehouseId = (int) ($l['warehouse_id'] ?? $defaultWh ?? 0);
                $wh = DB::table('warehouses')->where('company_id', $this->current->id())->where('id', $warehouseId)->first();
                if (! $wh || ! $wh->is_aktif) {
                    throw new SalesException("Baris {$n}: gudang tidak ditemukan atau nonaktif.", 'warehouse_invalid');
                }
                SalesInvoiceService::toBaseQty($item, $unitId, $qty); // validasi konversi satuan lebih awal
            }

            $taxId = array_key_exists('tax_code_id', $l) ? $l['tax_code_id'] : $item?->tax_code_jual_id;
            if ($taxId !== null) {
                $tax = TaxCode::query()->find((int) $taxId) ?? throw new SalesException("Baris {$n}: kode pajak tidak ditemukan.", 'tax_not_found');
                if (! in_array($tax->jenis, ['ppn', 'ppnbm'], true)) {
                    throw new SalesException("Baris {$n}: kode pajak {$tax->kode} belum didukung.", 'tax_kind_unsupported');
                }
            }

            $row = [
                'line_no' => $n, 'item_id' => $item?->getKey(), 'account_id' => $accountId, 'deskripsi' => $l['deskripsi'] ?? $item?->nama,
                'qty' => $qty, 'unit_id' => $unitId, 'harga' => $harga, 'diskon_persen' => Money::round((string) ($l['diskon_persen'] ?? '0')),
                'tax_code_id' => $taxId !== null ? (int) $taxId : null, 'jumlah' => '0', 'warehouse_id' => $warehouseId,
                'qty_terpenuhi' => '0', 'qty_sisa' => $this->tracksRemaining() && $barang ? $qty : '0',
            ];
            if ($this->tracksRemaining()) {
                $row += ['qty_dikirim' => '0', 'qty_ditagih' => '0'];
            }
            $out[] = $row;
        }
        if ($out === []) {
            throw new SalesException("{$this->label()} harus punya minimal satu baris.", 'no_lines');
        }

        return $out;
    }

    protected function writeLines(Model $doc, array $lines): void
    {
        foreach ($lines as $l) {
            $this->lineClass()::query()->create($l + ['company_id' => $doc->company_id, $this->fk() => $doc->getKey()]);
        }
    }
}
