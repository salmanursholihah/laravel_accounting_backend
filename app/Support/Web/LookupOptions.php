<?php

namespace App\Support\Web;

use App\Models\Account;
use App\Models\PaymentTerm;
use App\Models\TaxCode;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;

/** Pilihan dropdown untuk formulir Web (hanya data perusahaan aktif, hanya yang aktif). Bentuk: [id => teks]. */
final class LookupOptions
{
    public function __construct(private CurrentCompany $current)
    {
    }

    /** @return array<int,string> */
    public function paymentTerms(): array
    {
        return PaymentTerm::query()->where('is_aktif', true)->orderBy('jumlah_hari')->orderBy('nama')->get()
            ->mapWithKeys(fn (PaymentTerm $t) => [$t->id => "{$t->nama} ({$t->jumlah_hari} hari)"])->all();
    }

    /** @return array<int,string> */
    public function customerCategories(): array
    {
        return $this->categories('customer_categories');
    }

    /** @return array<int,string> */
    public function supplierCategories(): array
    {
        return $this->categories('supplier_categories');
    }

    /** Akun yang boleh diposting (bukan induk, aktif). @return array<int,string> */
    public function postableAccounts(): array
    {
        return Account::query()->where('is_header', false)->where('is_aktif', true)->orderBy('kode')->get(['id', 'kode', 'nama'])
            ->mapWithKeys(fn ($a) => [(int) $a->id => "{$a->kode} - {$a->nama}"])->all();
    }

    /** Rekening kas/bank, label memakai kode dan nama akunnya. @return array<int,string> */
    public function bankAccounts(bool $activeOnly = true): array
    {
        $q = DB::table('bank_accounts as b')
            ->join('accounts as a', fn ($j) => $j->on('a.id', '=', 'b.account_id')->on('a.company_id', '=', 'b.company_id'))
            ->where('b.company_id', $this->current->id())
            ->orderBy('a.kode');
        if ($activeOnly) {
            $q->where('b.is_aktif', true);
        }

        return $q->get(['b.id', 'a.kode', 'a.nama', 'b.nama_bank'])
            ->mapWithKeys(fn ($r) => [(int) $r->id => "{$r->kode} - {$r->nama}" . ($r->nama_bank ? " ({$r->nama_bank})" : '')])->all();
    }

    /** Kontak (pelanggan, pemasok, lainnya). @return array<int,string> */
    public function contacts(bool $activeOnly = true): array
    {
        $q = DB::table('contacts')->where('company_id', $this->current->id())->orderBy('nama');
        if ($activeOnly) {
            $q->where('is_aktif', true);
        }

        return $q->get(['id', 'kode', 'nama'])->mapWithKeys(fn ($r) => [(int) $r->id => "{$r->kode} - {$r->nama}"])->all();
    }

    /** Kode pajak aktif menurut jenis. @param list<string> $kinds @return array<int,string> */
    public function taxCodes(array $kinds): array
    {
        return TaxCode::query()->where('is_aktif', true)->whereIn('jenis', $kinds)->orderBy('kode')->get()
            ->mapWithKeys(fn (TaxCode $t) => [(int) $t->id => "{$t->kode} - {$t->nama}"])->all();
    }

    /** Pelanggan (kontak yang punya data pelanggan). @return array<int,string> */
    public function customers(bool $activeOnly = true): array
    {
        return $this->contactsOf('customers', $activeOnly);
    }

    /** Pemasok (kontak yang punya data pemasok). @return array<int,string> */
    public function suppliers(bool $activeOnly = true): array
    {
        return $this->contactsOf('suppliers', $activeOnly);
    }

    /** Barang dan jasa. @return array<int,string> */
    public function items(bool $activeOnly = true): array
    {
        $q = DB::table('items')->where('company_id', $this->current->id())->orderBy('kode');
        if ($activeOnly) {
            $q->where('is_aktif', true);
        }

        return $q->get(['id', 'kode', 'nama'])->mapWithKeys(fn ($r) => [(int) $r->id => "{$r->kode} - {$r->nama}"])->all();
    }

    /** Gudang aktif; gudang bawaan diberi tanda. @return array<int,string> */
    public function warehouses(bool $activeOnly = true): array
    {
        $q = DB::table('warehouses')->where('company_id', $this->current->id())->orderBy('kode');
        if ($activeOnly) {
            $q->where('is_aktif', true);
        }

        return $q->get(['id', 'kode', 'nama', 'is_default'])
            ->mapWithKeys(fn ($r) => [(int) $r->id => "{$r->kode} - {$r->nama}" . ($r->is_default ? ' (bawaan)' : '')])->all();
    }

    /** Metode pengiriman aktif. @return array<int,string> */
    public function shippingMethods(): array
    {
        return DB::table('shipping_methods')->where('company_id', $this->current->id())->where('is_aktif', true)->orderBy('kode')->get(['id', 'kode', 'nama'])
            ->mapWithKeys(fn ($r) => [(int) $r->id => "{$r->kode} - {$r->nama}"])->all();
    }

    /** Kontak aktif sebagai pilihan penjual. @return array<int,string> */
    public function salespeople(): array
    {
        return DB::table('contacts')->where('company_id', $this->current->id())->where('is_aktif', true)->orderBy('nama')->get(['id', 'kode', 'nama'])
            ->mapWithKeys(fn ($r) => [(int) $r->id => "{$r->kode} - {$r->nama}"])->all();
    }

    /** Kategori penjualan aktif. @return array<int,string> */
    public function salesCategories(): array
    {
        return DB::table('sales_categories')->where('company_id', $this->current->id())->where('is_aktif', true)->orderBy('kode')->get(['id', 'kode', 'nama'])
            ->mapWithKeys(fn ($r) => [(int) $r->id => "{$r->kode} - {$r->nama}"])->all();
    }

    /** Ketentuan FOB aktif. @return array<int,string> */
    public function fobTerms(): array
    {
        return DB::table('fob_terms')->where('company_id', $this->current->id())->where('is_aktif', true)->orderBy('kode')->get(['id', 'kode', 'nama'])
            ->mapWithKeys(fn ($r) => [(int) $r->id => "{$r->kode} - {$r->nama}"])->all();
    }

    /** Pekerjaan Pesanan yang sudah diposting dan belum selesai (untuk Penambahan Bahan Baku). @return array<int,string> */
    public function runningWorkOrders(): array
    {
        $items = DB::table('items')->where('company_id', $this->current->id())->pluck('nama', 'id');

        return DB::table('work_orders')->where('company_id', $this->current->id())->where('status', 'posted')->where('is_selesai', false)
            ->orderByDesc('id')->limit(300)->get(['id', 'nomor', 'item_hasil_id'])
            ->mapWithKeys(fn ($r) => [(int) $r->id => ($r->nomor ?: '#' . $r->id) . ' — ' . ($items[$r->item_hasil_id] ?? '—')])->all();
    }

    /** Perintah Stok Opname yang masih berjalan. @return array<int,string> */
    public function runningOpnameOrders(): array
    {
        $wh = DB::table('warehouses')->where('company_id', $this->current->id())->pluck('nama', 'id');

        return DB::table('stock_opname_orders')->where('company_id', $this->current->id())->where('status', 'berjalan')
            ->orderByDesc('id')->limit(300)->get(['id', 'nomor', 'tanggal', 'warehouse_id'])
            ->mapWithKeys(fn ($r) => [(int) $r->id => ($r->nomor ?: '#' . $r->id) . ' — ' . ($wh[$r->warehouse_id] ?? '—') . ' — ' . \Carbon\Carbon::parse($r->tanggal)->format('d/m/Y')])->all();
    }

    /** Faktur Pembelian yang sudah diposting dan masih punya sisa tagihan (untuk Perintah Pembayaran). @return array<int,string> */
    public function openPurchaseInvoices(): array
    {
        $contacts = DB::table('contacts')->where('company_id', $this->current->id())->pluck('nama', 'id');

        return DB::table('purchase_invoices')->where('company_id', $this->current->id())->where('status', 'posted')->where('sisa_tagihan', '>', 0)
            ->orderBy('jatuh_tempo')->orderBy('id')->limit(500)->get(['id', 'nomor', 'contact_id', 'sisa_tagihan', 'jatuh_tempo'])
            ->mapWithKeys(fn ($r) => [(int) $r->id => ($r->nomor ?: '#' . $r->id) . ' — ' . ($contacts[$r->contact_id] ?? '—') . ' — sisa Rp ' . number_format((float) $r->sisa_tagihan, 2, ',', '.')])->all();
    }

    /** Kontak yang punya baris di tabel ekstensi (customers/suppliers). @return array<int,string> */
    private function contactsOf(string $table, bool $activeOnly): array
    {
        $q = DB::table("{$table} as x")
            ->join('contacts as k', fn ($j) => $j->on('k.id', '=', 'x.contact_id')->on('k.company_id', '=', 'x.company_id'))
            ->where('x.company_id', $this->current->id())->orderBy('k.nama');
        if ($activeOnly) {
            $q->where('k.is_aktif', true);
        }

        return $q->get(['k.id', 'k.kode', 'k.nama'])->mapWithKeys(fn ($r) => [(int) $r->id => "{$r->kode} - {$r->nama}"])->all();
    }

    private function categories(string $table): array
    {
        return DB::table($table)->where('company_id', $this->current->id())->where('is_aktif', true)->orderBy('kode')->get(['id', 'kode', 'nama'])
            ->mapWithKeys(fn ($r) => [(int) $r->id => "{$r->kode} - {$r->nama}"])->all();
    }
}
