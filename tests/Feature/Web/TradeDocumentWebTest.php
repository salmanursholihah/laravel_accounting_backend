<?php

namespace Tests\Feature\Web;

use App\Models\GoodsReceipt;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReturn;
use App\Models\SalesDelivery;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\SalesQuotation;
use App\Models\SalesReturn;
use App\Models\User;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Services\Accounting\Posting\PostingOrchestrator;
use App\Services\Accounting\Tax\TaxCodeService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Purchasing\Invoices\PurchaseInvoiceService;
use App\Services\Purchasing\Orders\PurchaseOrderService;
use App\Services\Purchasing\Suppliers\SupplierService;
use App\Services\Sales\Customers\CustomerService;
use App\Services\Sales\Invoices\SalesInvoiceService;
use App\Services\Sales\Orders\SalesOrderService;
use App\Services\Stock\Ledger\StockLedgerService;
use App\Services\Stock\Masters\StockMasterService;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Panel Web dokumen Penjualan & Pembelian (batch dokumen 2): Penawaran, Pesanan, Pengiriman, Faktur, Retur (penjualan);
 * Pesanan, Penerimaan Barang, Faktur, Retur (pembelian). Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=TradeDocumentWebTest
 */
class TradeDocumentWebTest extends TestCase
{
    use RefreshDatabase;

    private const PATHS = [
        'penjualan/penawaran', 'penjualan/pesanan', 'penjualan/pengiriman-pesanan', 'penjualan/faktur', 'penjualan/retur',
        'pembelian/pesanan', 'pembelian/penerimaan-barang', 'pembelian/faktur', 'pembelian/retur',
    ];

    private User $owner;
    private Company $co;
    private int $unit;
    private int $gudang;
    private int $item;
    private int $customer; // contact_id
    private int $supplier; // contact_id
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        $this->co = app(CreateCompany::class)->handle($this->owner, [
            'nama' => 'PT Dagang ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang',
        ]);

        $this->in(function () {
            $m = app(StockMasterService::class);
            $ppn = app(TaxCodeService::class)->resolveByKode('PPN', '2026-03-10')->id;
            $this->unit = (int) $m->create('units', ['kode' => 'PCS', 'nama' => 'Pcs'], $this->owner)->id;
            $this->gudang = (int) $m->create('warehouses', ['kode' => 'GU', 'nama' => 'Gudang Utama', 'is_default' => true], $this->owner)->id;
            $this->item = (int) $m->create('items', [
                'kode' => 'BRS-5', 'nama' => 'Beras 5kg', 'unit_id' => $this->unit, 'harga_jual' => '1000000', 'harga_beli_standar' => '600000',
                'tax_code_jual_id' => $ppn, 'tax_code_beli_id' => $ppn,
            ], $this->owner)->id;
            $this->customer = (int) app(CustomerService::class)->create(['kode' => 'C-0001', 'nama' => 'CV Sinar Jaya'], $this->owner)['contact_id'];
            $this->supplier = (int) app(SupplierService::class)->create(['kode' => 'S-0001', 'nama' => 'PT Pemasok Jaya'], $this->owner)['contact_id'];
            app(StockLedgerService::class)->apply('uji_beli', 1, '2026-03-01', [['item_id' => $this->item, 'warehouse_id' => $this->gudang, 'arah' => 'in', 'qty' => '100', 'harga_satuan' => '600000']]);
        });
    }

    // ----------------------------------------------------------------------------- pembantu

    private function in(callable $fn): mixed
    {
        return app(CurrentCompany::class)->runAs($this->co, $fn);
    }

    private function reload(Model $m): Model
    {
        return $this->in(fn () => $m->newQuery()->findOrFail($m->getKey()));
    }

    private function web(): static
    {
        return $this->actingAs($this->owner, 'web')->withSession(['active_company' => $this->co->public_id]);
    }

    private function so(bool $open = true): SalesOrder
    {
        return $this->in(function () use ($open) {
            $so = app(SalesOrderService::class)->create([
                'tanggal' => '2026-03-10', 'contact_id' => $this->customer, 'lines' => [['item_id' => $this->item, 'qty' => '10']],
            ], $this->owner);

            return $open ? app(SalesOrderService::class)->open($so->id, $this->owner) : $so;
        });
    }

    /** runAs() mengosongkan keanggotaan, padahal cek hak orkestrator membacanya: pasang keanggotaan pemilik di dalam closure runAs. */
    private function asMember(): void
    {
        $m = CompanyUser::query()->where('company_id', $this->co->id)->where('user_id', $this->owner->id)->firstOrFail();
        app(\App\Services\Platform\Tenancy\CurrentCompany::class)->set($this->co, $m);
    }

    private function salesInvoice(bool $post = true): SalesInvoice
    {
        return $this->in(function () use ($post) {
            $inv = app(SalesInvoiceService::class)->create([
                'tanggal' => '2026-03-10', 'contact_id' => $this->customer, 'lines' => [['item_id' => $this->item, 'qty' => '10']],
            ], $this->owner);
            if ($post) {
                $this->asMember();
                app(PostingOrchestrator::class)->post('sales_invoice', $inv->id, $this->owner);
            }

            return $inv->fresh();
        });
    }

    private function po(bool $open = true): PurchaseOrder
    {
        return $this->in(function () use ($open) {
            $po = app(PurchaseOrderService::class)->create([
                'tanggal' => '2026-03-10', 'contact_id' => $this->supplier, 'lines' => [['item_id' => $this->item, 'qty' => '10']],
            ], $this->owner);

            return $open ? app(PurchaseOrderService::class)->open($po->id, $this->owner) : $po;
        });
    }

    private function purchaseInvoice(bool $post = true): PurchaseInvoice
    {
        $this->seq++;

        return $this->in(function () use ($post) {
            $inv = app(PurchaseInvoiceService::class)->create([
                'tanggal' => '2026-03-10', 'contact_id' => $this->supplier, 'no_faktur_pemasok' => 'INV-S-' . $this->seq, 'no_faktur_pajak' => '010.000-26.00000001',
                'lines' => [['item_id' => $this->item, 'qty' => '10']],
            ], $this->owner);
            if ($post) {
                $this->asMember();
                app(PostingOrchestrator::class)->post('purchase_invoice', $inv->id, $this->owner);
            }

            return $inv->fresh();
        });
    }

    // ----------------------------------------------------------------------------- umum

    public function test_tamu_diarahkan_ke_login(): void
    {
        foreach (self::PATHS as $p) {
            $this->get("/panel/{$p}")->assertRedirect(route('web.login'));
        }
    }

    public function test_semua_halaman_daftar_tampil(): void
    {
        foreach (self::PATHS as $p) {
            $this->web()->get("/panel/{$p}")->assertOk();
        }
    }

    public function test_form_baru_dokumen_bebas_memakai_komponen_baris_dan_dokumen_sumber_menampilkan_pemilih(): void
    {
        foreach (['penjualan/penawaran', 'penjualan/pesanan', 'penjualan/faktur', 'pembelian/pesanan', 'pembelian/faktur'] as $p) {
            $this->web()->get("/panel/{$p}/baru")->assertOk()->assertSee('data-lines', false);
        }
        foreach (['penjualan/pengiriman-pesanan', 'penjualan/retur', 'pembelian/penerimaan-barang', 'pembelian/retur'] as $p) {
            $this->web()->get("/panel/{$p}/baru")->assertOk()->assertSee('Langkah 1', false)->assertDontSee('data-lines', false);
        }
    }

    // ----------------------------------------------------------------------------- Penawaran dan Pesanan (alur Open)

    public function test_penawaran_draft_dibuka_lalu_dijadikan_pesanan(): void
    {
        $this->web()->post('/panel/penjualan/penawaran', [
            'tanggal' => '2026-03-10', 'contact_id' => $this->customer, 'memo' => 'Uji',
            'lines' => [['item_id' => $this->item, 'qty' => '10', 'harga' => '', 'tax_code_id' => ''], ['item_id' => '', 'qty' => '']],
        ])->assertSessionHasNoErrors();

        $q = $this->in(fn () => SalesQuotation::query()->firstOrFail());
        $this->assertSame('draft', $q->status);
        $this->assertNull($q->nomor);

        $this->web()->post("/panel/penjualan/penawaran/{$q->id}/open")->assertSessionHas('success');
        $q = $this->reload($q);
        $this->assertSame('open', $q->status);
        $this->assertNotNull($q->nomor);

        $this->web()->post("/panel/penjualan/penawaran/{$q->id}/jadikan-pesanan")->assertSessionHas('success');
        $so = $this->in(fn () => SalesOrder::query()->firstOrFail());
        $this->assertSame('draft', $so->status);
        $this->web()->get("/panel/penjualan/pesanan/{$so->id}")->assertOk();
    }

    public function test_pesanan_dibatalkan_butuh_alasan(): void
    {
        $so = $this->so();

        $this->web()->post("/panel/penjualan/pesanan/{$so->id}/batal", ['alasan' => ''])->assertSessionHasErrors('alasan');
        $this->assertSame('open', $this->reload($so)->status);

        $this->web()->post("/panel/penjualan/pesanan/{$so->id}/batal", ['alasan' => 'Pelanggan batal'])->assertSessionHas('success');
        $this->assertSame('canceled', $this->reload($so)->status);
    }

    public function test_pesanan_open_bisa_ditutup_manual(): void
    {
        $so = $this->so();

        $this->web()->post("/panel/penjualan/pesanan/{$so->id}/tutup")->assertSessionHas('success');
        $this->assertSame('closed', $this->reload($so)->status);
    }

    public function test_pesanan_draft_bisa_diubah_dan_dihapus_tetapi_tidak_setelah_open(): void
    {
        $so = $this->so(false);

        $this->web()->get("/panel/penjualan/pesanan/{$so->id}/ubah")->assertOk()->assertSee('data-lines', false);
        $this->web()->put("/panel/penjualan/pesanan/{$so->id}", [
            'tanggal' => '2026-03-11', 'contact_id' => $this->customer, 'version' => $so->version,
            'lines' => [['item_id' => $this->item, 'qty' => '4', 'tax_code_id' => '']],
        ])->assertSessionHasNoErrors();
        $this->assertSame('4.0000', (string) $this->in(fn () => SalesOrder::query()->find($so->id)->lines->first()->qty));

        $this->web()->post("/panel/penjualan/pesanan/{$so->id}/open")->assertSessionHas('success');
        $this->web()->get("/panel/penjualan/pesanan/{$so->id}/ubah")->assertRedirect("/panel/penjualan/pesanan/{$so->id}")->assertSessionHas('error');

        $draft = $this->so(false);
        $this->web()->delete("/panel/penjualan/pesanan/{$draft->id}")->assertRedirect('/panel/penjualan/pesanan');
        $this->assertSame(0, $this->in(fn () => SalesOrder::query()->where('id', $draft->id)->count()));
    }

    public function test_tanpa_satu_pun_baris_terisi_ditolak(): void
    {
        $this->web()->post('/panel/penjualan/pesanan', [
            'tanggal' => '2026-03-10', 'contact_id' => $this->customer, 'lines' => [['item_id' => '', 'qty' => '']],
        ])->assertSessionHasErrors('lines');
        $this->assertSame(0, $this->in(fn () => SalesOrder::query()->count()));
    }

    // ----------------------------------------------------------------------------- Faktur Penjualan (alur Posting)

    public function test_faktur_penjualan_draft_diposting_lalu_di_void(): void
    {
        $this->web()->post('/panel/penjualan/faktur', [
            'tanggal' => '2026-03-10', 'contact_id' => $this->customer, 'diskon' => '', 'biaya_kirim' => '', 'harga_termasuk_pajak' => '0',
            'lines' => [['item_id' => $this->item, 'qty' => '10', 'harga' => '', 'diskon_persen' => '', 'tax_code_id' => '', 'warehouse_id' => '']],
        ])->assertSessionHasNoErrors();

        $inv = $this->in(fn () => SalesInvoice::query()->firstOrFail());
        $this->assertSame('draft', $inv->status);
        $this->assertSame('11100000.0000', (string) $inv->total);
        $this->web()->get("/panel/penjualan/faktur/{$inv->id}")->assertOk()->assertSee('Beras 5kg');

        $this->web()->post("/panel/penjualan/faktur/{$inv->id}/posting")->assertRedirect("/panel/penjualan/faktur/{$inv->id}")->assertSessionHas('success');
        $inv = $this->reload($inv);
        $this->assertSame('posted', $inv->status);
        $this->assertNotNull($inv->nomor);

        $this->web()->post("/panel/penjualan/faktur/{$inv->id}/void", ['alasan' => ''])->assertSessionHasErrors('alasan');
        $this->web()->post("/panel/penjualan/faktur/{$inv->id}/void", ['alasan' => 'Salah input'])->assertSessionHas('success');
        $this->assertSame('void', $this->reload($inv)->status);
    }

    public function test_pajak_none_sengaja_tanpa_pajak(): void
    {
        $this->web()->post('/panel/penjualan/faktur', [
            'tanggal' => '2026-03-10', 'contact_id' => $this->customer,
            'lines' => [['item_id' => $this->item, 'qty' => '10', 'tax_code_id' => 'none']],
        ])->assertSessionHasNoErrors();

        $inv = $this->in(fn () => SalesInvoice::query()->firstOrFail());
        $this->assertSame('10000000.0000', (string) $inv->total);
    }

    public function test_faktur_posted_tidak_bisa_diubah_atau_dihapus(): void
    {
        $inv = $this->salesInvoice();

        $this->web()->get("/panel/penjualan/faktur/{$inv->id}/ubah")->assertRedirect("/panel/penjualan/faktur/{$inv->id}")->assertSessionHas('error');
        $this->web()->delete("/panel/penjualan/faktur/{$inv->id}")->assertSessionHas('error');
        $this->assertSame('posted', $this->reload($inv)->status);
    }

    // ----------------------------------------------------------------------------- Pengiriman dan Retur Penjualan (dokumen sumber)

    public function test_pengiriman_dibuat_dari_pesanan_lalu_diposting(): void
    {
        $so = $this->so();

        $this->web()->get('/panel/penjualan/pengiriman-pesanan/baru')->assertOk()->assertSee($so->nomor);
        $this->web()->get("/panel/penjualan/pengiriman-pesanan/baru?sumber={$so->id}")->assertOk()->assertSee('so_line_no', false)->assertSee('Beras 5kg');

        $this->web()->post('/panel/penjualan/pengiriman-pesanan', [
            'sales_order_id' => $so->id, 'tanggal' => '2026-03-12', 'gudang_asal_id' => '', 'shipping_method_id' => '', 'no_resi' => 'RESI-1',
            'lines' => [['so_line_no' => 1, 'qty' => '4']],
        ])->assertSessionHasNoErrors();

        $do = $this->in(fn () => SalesDelivery::query()->firstOrFail());
        $this->assertSame('draft', $do->status);
        $this->web()->get("/panel/penjualan/pengiriman-pesanan/{$do->id}/ubah")->assertOk()->assertSee('name="lines[0][qty]"', false);

        $this->web()->post("/panel/penjualan/pengiriman-pesanan/{$do->id}/posting")->assertSessionHas('success');
        $this->assertSame('posted', $this->reload($do)->status);
        $this->assertSame('partial', $this->reload($so)->status);
    }

    public function test_pengiriman_dengan_qty_kosong_semua_ditolak(): void
    {
        $so = $this->so();

        $this->web()->post('/panel/penjualan/pengiriman-pesanan', [
            'sales_order_id' => $so->id, 'tanggal' => '2026-03-12', 'lines' => [['so_line_no' => 1, 'qty' => '']],
        ])->assertSessionHasErrors('lines');
        $this->assertSame(0, $this->in(fn () => SalesDelivery::query()->count()));
    }

    public function test_retur_penjualan_dibuat_dari_faktur_posted_lalu_diposting(): void
    {
        $inv = $this->salesInvoice();

        $this->web()->get("/panel/penjualan/retur/baru?sumber={$inv->id}")->assertOk()->assertSee('Qty diretur');
        $this->web()->post('/panel/penjualan/retur', [
            'sales_invoice_id' => $inv->id, 'tanggal' => '2026-03-15', 'jenis_koreksi' => 'kurangi_piutang', 'alasan' => 'Barang rusak',
            'lines' => [['line_no' => 1, 'qty' => '2']],
        ])->assertSessionHasNoErrors();

        $ret = $this->in(fn () => SalesReturn::query()->firstOrFail());
        $this->assertSame('draft', $ret->status);

        $this->web()->post("/panel/penjualan/retur/{$ret->id}/posting")->assertSessionHas('success');
        $this->assertSame('posted', $this->reload($ret)->status);
    }

    public function test_retur_dari_faktur_draft_ditolak_di_pemilih(): void
    {
        $inv = $this->salesInvoice(false);

        $this->web()->get("/panel/penjualan/retur/baru?sumber={$inv->id}")->assertRedirect('/panel/penjualan/retur/baru')->assertSessionHas('error');
    }

    // ----------------------------------------------------------------------------- Pembelian

    public function test_pesanan_pembelian_dibuka_lalu_penerimaan_barang_diposting(): void
    {
        $po = $this->po();
        $this->assertSame('open', $po->status);

        $this->web()->get("/panel/pembelian/penerimaan-barang/baru?sumber={$po->id}")->assertOk()->assertSee('po_line_no', false);
        $this->web()->post('/panel/pembelian/penerimaan-barang', [
            'purchase_order_id' => $po->id, 'tanggal' => '2026-03-12', 'gudang_id' => '', 'no_surat_jalan_pemasok' => 'SJ-1',
            'lines' => [['po_line_no' => 1, 'qty' => '6']],
        ])->assertSessionHasNoErrors();

        $gr = $this->in(fn () => GoodsReceipt::query()->firstOrFail());
        $this->assertSame('draft', $gr->status);
        $this->web()->post("/panel/pembelian/penerimaan-barang/{$gr->id}/posting")->assertSessionHas('success');
        $this->assertSame('posted', $this->reload($gr)->status);
    }

    public function test_faktur_pembelian_butuh_nomor_faktur_pemasok_lalu_diposting(): void
    {
        $this->web()->post('/panel/pembelian/faktur', [
            'tanggal' => '2026-03-10', 'contact_id' => $this->supplier, 'no_faktur_pemasok' => '', 'dapat_dikreditkan' => '1',
            'lines' => [['item_id' => $this->item, 'qty' => '10']],
        ])->assertSessionHasErrors('no_faktur_pemasok');

        $this->web()->post('/panel/pembelian/faktur', [
            'tanggal' => '2026-03-10', 'contact_id' => $this->supplier, 'no_faktur_pemasok' => 'INV-WEB-1', 'no_faktur_pajak' => '010.000-26.00000009',
            'dapat_dikreditkan' => '1', 'harga_termasuk_pajak' => '0', 'diskon' => '',
            'lines' => [['item_id' => $this->item, 'qty' => '10']],
        ])->assertSessionHasNoErrors();

        $inv = $this->in(fn () => PurchaseInvoice::query()->firstOrFail());
        $this->assertSame('draft', $inv->status);
        $this->web()->post("/panel/pembelian/faktur/{$inv->id}/posting")->assertSessionHas('success');
        $this->assertSame('posted', $this->reload($inv)->status);
    }

    public function test_retur_pembelian_dari_faktur_posted(): void
    {
        $inv = $this->purchaseInvoice();

        $this->web()->get("/panel/pembelian/retur/baru?sumber={$inv->id}")->assertOk()->assertSee('Qty diretur');
        $this->web()->post('/panel/pembelian/retur', [
            'purchase_invoice_id' => $inv->id, 'tanggal' => '2026-03-15', 'alasan' => 'Cacat',
            'lines' => [['line_no' => 1, 'qty' => '3']],
        ])->assertSessionHasNoErrors();

        $ret = $this->in(fn () => PurchaseReturn::query()->firstOrFail());
        $this->web()->post("/panel/pembelian/retur/{$ret->id}/posting")->assertSessionHas('success');
        $this->assertSame('posted', $this->reload($ret)->status);
    }

    // ----------------------------------------------------------------------------- akses

    public function test_dokumen_perusahaan_lain_tidak_bisa_dibuka(): void
    {
        $inv = $this->salesInvoice(false);
        $other = User::factory()->create()->fresh();
        $c2 = app(CreateCompany::class)->handle($other, ['nama' => 'PT Lain ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01']);

        $this->actingAs($other, 'web')->withSession(['active_company' => $c2->public_id])
            ->get("/panel/penjualan/faktur/{$inv->id}")->assertNotFound();
    }

    public function test_menu_samping_memuat_dokumen_penjualan_dan_pembelian(): void
    {
        $this->web()->get('/panel/penjualan/faktur')->assertOk()->assertSee('Faktur Penjualan')->assertSee('Retur Pembelian');
    }
}
