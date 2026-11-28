<?php

namespace Tests\Feature\Web;

use App\Models\Company;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\Accounting\Tax\TaxCodeService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Sales\Customers\CustomerService;
use App\Services\Sales\Invoices\SalesInvoiceService;
use App\Services\Stock\Ledger\StockLedgerService;
use App\Services\Stock\Masters\StockMasterService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Batch 3: Pratinjau Jurnal (simulasi lalu rollback), info bantu form (limit kredit, stok/HPP), label "Ajukan Persetujuan".
 * Memerlukan MySQL asli. Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=JournalPreviewWebTest
 */
class JournalPreviewWebTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Company $co;
    private int $item;
    private int $gudang;
    private int $customer;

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
            $unit = (int) $m->create('units', ['kode' => 'PCS', 'nama' => 'Pcs'], $this->owner)->id;
            $this->gudang = (int) $m->create('warehouses', ['kode' => 'GU', 'nama' => 'Gudang Utama', 'is_default' => true], $this->owner)->id;
            $this->item = (int) $m->create('items', [
                'kode' => 'BRS-5', 'nama' => 'Beras 5kg', 'unit_id' => $unit, 'harga_jual' => '1000000', 'harga_beli_standar' => '600000',
                'tax_code_jual_id' => $ppn, 'tax_code_beli_id' => $ppn,
            ], $this->owner)->id;
            $this->customer = (int) app(CustomerService::class)->create(['kode' => 'C-0001', 'nama' => 'CV Sinar Jaya', 'limit_kredit' => '50000000'], $this->owner)['contact_id'];
            app(StockLedgerService::class)->apply('uji_beli', 1, '2026-03-01', [['item_id' => $this->item, 'warehouse_id' => $this->gudang, 'arah' => 'in', 'qty' => '100', 'harga_satuan' => '600000']]);
        });
    }

    private function in(callable $fn): mixed
    {
        return app(CurrentCompany::class)->runAs($this->co, $fn);
    }

    private function web(): static
    {
        return $this->actingAs($this->owner, 'web')->withSession(['active_company' => $this->co->public_id]);
    }

    private function snapshot(): array
    {
        return [
            'invoices' => DB::table('sales_invoices')->count(),
            'journals' => DB::table('journals')->count(),
            'journal_lines' => DB::table('journal_lines')->count(),
            'stock_ledger' => DB::table('stock_ledger')->count(),
            'audit' => DB::table('audit_logs')->count(),
            'outbox' => DB::table('outbox_events')->count(),
            'seq' => DB::table('number_sequences')->get()->map(fn ($r) => $r->nomor_berikut)->all(),
        ];
    }

    private function payload(): array
    {
        return ['tanggal' => '2026-03-10', 'contact_id' => $this->customer, 'lines' => [['item_id' => $this->item, 'qty' => '10']]];
    }

    public function test_pratinjau_dari_form_menampilkan_jurnal_seimbang_dan_tidak_menyimpan_apa_pun(): void
    {
        $before = $this->snapshot();

        $res = $this->web()->post('/panel/penjualan/faktur/pratinjau-jurnal', $this->payload());

        $res->assertOk()->assertSee('Pratinjau Jurnal')->assertSee('seimbang')->assertSee('11.100.000,00');
        $this->assertSame($before, $this->snapshot(), 'Pratinjau tidak boleh meninggalkan draft, nomor, jurnal, stok, audit, atau outbox.');
    }

    public function test_pratinjau_draft_tersimpan_tidak_mengubah_dokumen(): void
    {
        $inv = $this->in(fn () => app(SalesInvoiceService::class)->create($this->payload(), $this->owner));
        $before = $this->snapshot();

        $this->web()->get("/panel/penjualan/faktur/{$inv->id}/pratinjau-jurnal")->assertOk()->assertSee('seimbang');

        $this->assertSame($before, $this->snapshot());
        $this->assertSame('draft', DB::table('sales_invoices')->where('id', $inv->id)->value('status'));
        $this->assertNull(DB::table('sales_invoices')->where('id', $inv->id)->value('nomor'));
    }

    public function test_pratinjau_mode_ubah_memakai_draft_yang_ada_tanpa_menyimpan_perubahan(): void
    {
        $inv = $this->in(fn () => app(SalesInvoiceService::class)->create($this->payload(), $this->owner));
        $payload = $this->payload();
        $payload['lines'][0]['qty'] = '20';
        $payload['draft_id'] = $inv->id;
        $payload['version'] = $inv->version;

        $this->web()->post('/panel/penjualan/faktur/pratinjau-jurnal', $payload)->assertOk()->assertSee('22.200.000,00');

        $qty = (float) DB::table('sales_invoices_lines')->where('sales_invoice_id', $inv->id)->value('qty');
        $this->assertSame(10.0, $qty, 'Perubahan qty dari pratinjau harus dibatalkan.');
    }

    public function test_pratinjau_stok_kurang_menampilkan_alasan_penolakan_bukan_galat_server(): void
    {
        $payload = $this->payload();
        $payload['lines'][0]['qty'] = '9999';

        $this->web()->post('/panel/penjualan/faktur/pratinjau-jurnal', $payload)->assertOk()->assertSee('Belum bisa diposting');
    }

    public function test_pratinjau_periode_terkunci_ditolak_dengan_pesan(): void
    {
        $this->in(fn () => DB::table('accounting_periods')->where('company_id', $this->co->id)->where('tanggal_mulai', '<=', '2026-03-10')->where('tanggal_selesai', '>=', '2026-03-10')->update(['status' => 'closed']));

        $this->web()->post('/panel/penjualan/faktur/pratinjau-jurnal', $this->payload())->assertOk()->assertSee('Belum bisa diposting');
    }

    public function test_pratinjau_form_tidak_lengkap_mengembalikan_422_json(): void
    {
        $this->web()->postJson('/panel/penjualan/faktur/pratinjau-jurnal', ['tanggal' => '2026-03-10'])->assertStatus(422);
    }

    public function test_dokumen_alur_open_tidak_punya_rute_pratinjau(): void
    {
        $this->web()->post('/panel/penjualan/pesanan/pratinjau-jurnal', $this->payload())->assertStatus(404)->assertStatus(404);
    }

    public function test_info_form_mengembalikan_limit_kredit_stok_dan_hpp_untuk_pemilik(): void
    {
        $res = $this->web()->getJson('/panel/penjualan/faktur/info-form?side=sales&contact_id=' . $this->customer . '&p[]=' . $this->item . ':')->assertOk();

        $res->assertJsonPath('customer.limit', '50000000.0000')->assertJsonPath('customer.piutang_jt', fn ($v) => (float) $v === 0.0);
        $key = $this->item . ':';
        $this->assertSame(100.0, (float) $res->json("stock.{$key}.qty"));
        $this->assertSame(600000.0, (float) $res->json("stock.{$key}.hpp"));
    }

    public function test_form_baru_memuat_tombol_pratinjau_dan_halaman_show_draft_memuat_tombol_posting_dinamis(): void
    {
        $this->web()->get('/panel/penjualan/faktur/baru')->assertOk()->assertSee('data-preview-url', false)->assertSee('Pratinjau Jurnal');
        $this->web()->get('/panel/pembelian/pesanan/baru')->assertOk()->assertSee('tidak menghasilkan jurnal');

        $inv = $this->in(fn () => app(SalesInvoiceService::class)->create($this->payload(), $this->owner));
        $this->web()->get("/panel/penjualan/faktur/{$inv->id}")->assertOk()->assertSee('Pratinjau Jurnal')->assertSee('>Posting<', false);
    }
}
