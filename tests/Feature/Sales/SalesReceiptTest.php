<?php

namespace Tests\Feature\Sales;

use App\Models\User;
use App\Modules\Accounting\ChartOfAccounts\Account;
use App\Modules\Accounting\ChartOfAccounts\SystemAccountService;
use App\Modules\Accounting\PaymentTerms\PaymentTerm;
use App\Modules\Accounting\Posting\PostingException;
use App\Modules\Accounting\Posting\PostingOrchestrator;
use App\Modules\Accounting\Tax\TaxCodeService;
use App\Modules\CashBank\BankAccounts\BankAccountService;
use App\Modules\Platform\Actions\CreateCompany;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Models\CompanyUser;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Tenancy\CurrentCompany;
use App\Modules\Sales\Customers\CustomerService;
use App\Modules\Sales\Invoices\SalesInvoiceService;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Receipts\SalesReceiptService;
use App\Modules\Sales\SalesException;
use App\Modules\Stock\Ledger\StockLedgerService;
use App\Modules\Stock\Masters\StockMasterService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Penerimaan Penjualan + alokasi ALG-06. Tiga faktur (harga jual 1.000.000, PPN 12% DPP 11/12 = 11%):
 *   C: 5 unit, jatuh tempo 01/03 = 5.550.000 . A: 10 unit, jatuh tempo 17/03 = 11.100.000 . B: 2 unit, jatuh tempo 04/04 = 2.220.000.
 * BELUM pernah dijalankan oleh penulisnya (tanpa MySQL/vendor); jalankan di MySQL 8 asli.
 */
class SalesReceiptTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Company $co;
    private int $customer;
    private int $item;
    private int $bank; // bank_accounts.id
    /** @var array<string,int> id faktur menurut nama */
    private array $inv = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);

        $this->owner = User::factory()->create();
        $this->co = app(CreateCompany::class)->handle($this->owner, ['nama' => 'PT Terima ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang']);
        $this->as($this->owner);

        $m = app(StockMasterService::class);
        $unit = (int) $m->create('units', ['kode' => 'PCS', 'nama' => 'Pcs'], $this->owner)->id;
        $gudang = (int) $m->create('warehouses', ['kode' => 'GU', 'nama' => 'Gudang Utama', 'is_default' => true], $this->owner)->id;
        $this->item = (int) $m->create('items', [
            'kode' => 'BRS-5', 'nama' => 'Beras 5kg', 'unit_id' => $unit, 'harga_jual' => '1000000',
            'tax_code_jual_id' => app(TaxCodeService::class)->resolveByKode('PPN', '2026-03-10')->id,
        ], $this->owner)->id;
        app(StockLedgerService::class)->apply('uji_beli', 1, '2026-03-01', [['item_id' => $this->item, 'warehouse_id' => $gudang, 'arah' => 'in', 'qty' => '30', 'harga_satuan' => '600000']]);

        $this->customer = (int) app(CustomerService::class)->create(['kode' => 'C-0001', 'nama' => 'CV Sinar Jaya'], $this->owner)['contact_id'];
        $this->bank = (int) app(BankAccountService::class)->create(['account_id' => $this->accKode('1-1120'), 'nama_bank' => 'BCA'], $this->owner)->id;

        // urutan id (C, B, A) sengaja berbeda dari urutan jatuh tempo (C, A, B)
        $this->inv['C'] = $this->postedInvoice('2026-03-01', 'Tunai', '5');
        $this->inv['B'] = $this->postedInvoice('2026-03-05', 'Net 30', '2');
        $this->inv['A'] = $this->postedInvoice('2026-03-10', 'Net 7', '10');
    }

    // ----------------------------------------------------------------------------- pembantu

    private function as(User $u): void
    {
        app(CurrentCompany::class)->set($this->co, CompanyUser::where(['company_id' => $this->co->id, 'user_id' => $u->id])->firstOrFail());
        app(\App\Modules\Platform\Access\PermissionChecker::class)->flush();
    }

    private function member(string $role): User
    {
        $u = User::factory()->create();
        CompanyUser::create(['company_id' => $this->co->id, 'user_id' => $u->id, 'status' => 'active', 'role_id' => Role::whereNull('company_id')->where('nama', $role)->value('id')]);

        return $u;
    }

    private function accKode(string $kode): int
    {
        return (int) Account::query()->where('kode', $kode)->value('id');
    }

    private function orch(): PostingOrchestrator
    {
        return app(PostingOrchestrator::class);
    }

    private function postedInvoice(string $tanggal, string $term, string $qty): int
    {
        $id = (int) app(SalesInvoiceService::class)->create([
            'tanggal' => $tanggal, 'contact_id' => $this->customer,
            'payment_term_id' => PaymentTerm::query()->where('nama', $term)->value('id'),
            'lines' => [['item_id' => $this->item, 'qty' => $qty]],
        ], $this->owner)->id;
        $this->orch()->post('sales_invoice', $id, $this->owner);

        return $id;
    }

    private function receipt(string $nominal, array $over = [], ?User $by = null, string $tanggal = '2026-03-20'): int
    {
        return (int) app(SalesReceiptService::class)->create($over + [
            'tanggal' => $tanggal, 'contact_id' => $this->customer, 'rekening_id' => $this->bank, 'nominal' => $nominal,
        ], $by ?? $this->owner)->id;
    }

    private function invoice(string $k): SalesInvoice
    {
        return SalesInvoice::query()->findOrFail($this->inv[$k]);
    }

    private function assertMoney(string $expected, mixed $actual, string $m = ''): void
    {
        $this->assertSame(0, bccomp($expected, (string) $actual, 4), "{$m} diharapkan {$expected}, didapat {$actual}");
    }

    private function assertInvoice(string $k, string $dibayar, string $sisa, string $status): void
    {
        $i = $this->invoice($k);
        $this->assertMoney($dibayar, $i->total_dibayar, "faktur {$k} dibayar");
        $this->assertMoney($sisa, $i->sisa_tagihan, "faktur {$k} sisa");
        $this->assertSame($status, $i->status_pembayaran, "faktur {$k} status");
    }

    // ----------------------------------------------------------------------------- tes

    public function test_faktur_awal_sesuai_perhitungan(): void
    {
        $this->assertInvoice('C', '0', '5550000', 'belum');
        $this->assertInvoice('A', '0', '11100000', 'belum');
        $this->assertInvoice('B', '0', '2220000', 'belum');
    }

    public function test_alokasi_otomatis_jatuh_tempo_terlama_dulu_dan_jurnal_bank_ke_piutang(): void
    {
        $id = $this->receipt('8000000');
        $r = $this->orch()->post('sales_receipt', $id, $this->owner);

        $this->assertSame('RC/2026/03/00001', $r->nomor);
        $this->assertInvoice('C', '5550000', '0', 'lunas');             // jatuh tempo 01/03 lunas dulu
        $this->assertInvoice('A', '2450000', '8650000', 'sebagian');    // sisa 2.450.000 ke faktur berikutnya (17/03), bukan B (id lebih kecil)
        $this->assertInvoice('B', '0', '2220000', 'belum');

        $alokasi = DB::table('sales_receipt_allocations')->where('sales_receipt_id', $id)->pluck('nominal_dialokasikan', 'sales_invoice_id');
        $this->assertCount(2, $alokasi);
        $this->assertMoney('8000000', $alokasi->sum());

        $j = DB::table('journals')->where(['source_type' => 'sales_receipt', 'source_id' => $id])->first();
        $piutang = DB::table('journal_lines')->where(['journal_id' => $j->id, 'account_id' => (int) app(SystemAccountService::class)->resolve('piutang_usaha')->getKey()])->first();
        $bank = DB::table('journal_lines')->where(['journal_id' => $j->id, 'account_id' => $this->accKode('1-1120')])->first();
        $this->assertMoney('8000000', $piutang->kredit);
        $this->assertSame($this->customer, (int) $piutang->contact_id); // subledger piutang pelanggan
        $this->assertMoney('8000000', $bank->debit);
    }

    public function test_alokasi_manual_dan_validasinya(): void
    {
        $id = $this->receipt('3000000', ['allocations' => [
            ['sales_invoice_id' => $this->inv['B'], 'nominal' => '2220000'],
            ['sales_invoice_id' => $this->inv['A'], 'nominal' => '780000'],
        ]]);
        $this->orch()->post('sales_receipt', $id, $this->owner);

        $this->assertInvoice('B', '2220000', '0', 'lunas');
        $this->assertInvoice('A', '780000', '10320000', 'sebagian');
        $this->assertInvoice('C', '0', '5550000', 'belum');

        foreach ([
            [['allocations' => [['sales_invoice_id' => $this->inv['C'], 'nominal' => '5550001']]], '5550001'],  // melebihi sisa
            [['allocations' => [['sales_invoice_id' => $this->inv['C'], 'nominal' => '100']]], '200'],          // jumlah != nominal
            [['allocations' => [['sales_invoice_id' => 999999, 'nominal' => '100']]], '100'],                  // faktur tak dikenal
            [['allocations' => [['sales_invoice_id' => $this->inv['C'], 'nominal' => '50'], ['sales_invoice_id' => $this->inv['C'], 'nominal' => '50']]], '100'], // ganda
        ] as [$over, $nominal]) {
            try {
                $this->receipt($nominal, $over);
                $this->fail('Seharusnya ditolak.');
            } catch (SalesException $e) {
                $this->assertSame('allocation_invalid', $e->errorCode);
            }
        }
    }

    public function test_penerimaan_tidak_mengalokasi_faktur_bertanggal_setelah_penerimaan(): void
    {
        $id = $this->receipt('8000000', [], null, '2026-03-02'); // hanya faktur C (01/03) yang sudah ada pada 02/03
        try {
            $this->orch()->post('sales_receipt', $id, $this->owner);
            $this->fail('Seharusnya ditolak: nominal melebihi sisa faktur yang sudah ada.');
        } catch (PostingException $e) {
            $this->assertStringContainsString('melebihi', $e->getMessage());
        }

        $ok = $this->receipt('5550000', [], null, '2026-03-02');
        $this->orch()->post('sales_receipt', $ok, $this->owner);
        $this->assertInvoice('C', '5550000', '0', 'lunas');
        $this->assertInvoice('A', '0', '11100000', 'belum');
    }

    public function test_kelebihan_nominal_membatalkan_semuanya_dan_nomor_tidak_berlubang(): void
    {
        $journalsSebelum = DB::table('journals')->count();
        $id = $this->receipt('30000000'); // total sisa semua faktur hanya 18.870.000

        try {
            $this->orch()->post('sales_receipt', $id, $this->owner);
            $this->fail('Seharusnya ditolak.');
        } catch (PostingException $e) {
            $this->assertStringContainsString('melebihi', $e->getMessage());
        }

        $this->assertSame('draft', app(SalesReceiptService::class)->find($id)->status);
        $this->assertSame($journalsSebelum, DB::table('journals')->count());
        $this->assertInvoice('C', '0', '5550000', 'belum');
        $this->assertSame(0, DB::table('sales_receipt_allocations')->where('sales_receipt_id', $id)->count());

        $ok = $this->receipt('1000000');
        $this->assertSame('RC/2026/03/00001', $this->orch()->post('sales_receipt', $ok, $this->owner)->nomor);
    }

    public function test_faktur_dengan_penerimaan_aktif_tidak_bisa_void_sampai_penerimaan_di_void(): void
    {
        $id = $this->receipt('5550000');
        $this->orch()->post('sales_receipt', $id, $this->owner);

        try {
            $this->orch()->void('sales_invoice', $this->inv['C'], 'salah', $this->owner);
            $this->fail('Seharusnya ditolak.');
        } catch (PostingException $e) {
            $this->assertSame('has_active_children', $e->errorCode);
            $this->assertStringContainsString('RC/2026/03/00001', $e->getMessage());
        }

        $this->orch()->void('sales_receipt', $id, 'batal terima', $this->owner);
        $this->assertSame('void', app(SalesReceiptService::class)->find($id)->status);
        $this->assertInvoice('C', '0', '5550000', 'belum'); // sisa tagihan pulih
        $this->assertTrue(DB::table('journals')->where('reversed_of_id', DB::table('journals')->where(['source_type' => 'sales_receipt', 'source_id' => $id])->value('id'))->exists());

        $this->orch()->void('sales_invoice', $this->inv['C'], 'salah', $this->owner); // kini boleh
        $this->assertSame('void', $this->invoice('C')->status);
    }

    public function test_void_penerimaan_sebagian_mengembalikan_status_sebagian(): void
    {
        $p1 = $this->receipt('1000000');
        $p2 = $this->receipt('500000');
        $this->orch()->post('sales_receipt', $p1, $this->owner);
        $this->orch()->post('sales_receipt', $p2, $this->owner);
        $this->assertInvoice('C', '1500000', '4050000', 'sebagian');

        $this->orch()->void('sales_receipt', $p2, 'x', $this->owner);
        $this->assertInvoice('C', '1000000', '4550000', 'sebagian');
        $this->orch()->void('sales_receipt', $p1, 'x', $this->owner);
        $this->assertInvoice('C', '0', '5550000', 'belum');
    }

    public function test_draft_hanya_bisa_diubah_sebelum_posting_dan_versi_basi_ditolak(): void
    {
        $svc = app(SalesReceiptService::class);
        $id = $this->receipt('1000000');

        $u = $svc->update($id, ['tanggal' => '2026-03-20', 'contact_id' => $this->customer, 'rekening_id' => $this->bank, 'nominal' => '1200000', 'version' => 1], $this->owner);
        $this->assertSame(2, (int) $u->version);
        $this->assertMoney('1200000', $u->nominal);

        try {
            $svc->update($id, ['tanggal' => '2026-03-20', 'contact_id' => $this->customer, 'rekening_id' => $this->bank, 'nominal' => '1', 'version' => 1], $this->owner);
            $this->fail('Seharusnya konflik.');
        } catch (SalesException $e) {
            $this->assertSame('edit_conflict', $e->errorCode);
        }

        $this->orch()->post('sales_receipt', $id, $this->owner);
        $this->expectException(SalesException::class);
        $svc->delete($id);
    }

    public function test_daftar_faktur_terbuka_dengan_saran_alokasi(): void
    {
        $r = app(SalesReceiptService::class)->openInvoices($this->customer, '8000000');

        $this->assertSame([$this->inv['C'], $this->inv['A'], $this->inv['B']], array_column($r['faktur'], 'id')); // urut jatuh tempo
        $this->assertMoney('18870000', $r['total_sisa']);
        $this->assertSame([$this->inv['C'], $this->inv['A']], array_column($r['saran_alokasi'], 'invoice_id'));
        $this->assertMoney('0', $r['belum_teralokasi']);
    }

    public function test_http_alur_penuh_dan_hak_akses_kasir(): void
    {
        $h = ['X-Company-Id' => $this->co->public_id];
        $kasir = $this->member('Kasir');
        $payload = ['tanggal' => '2026-03-20', 'contact_id' => $this->customer, 'rekening_id' => $this->bank, 'nominal' => '5550000'];
        $faktur = $this->inv['C'];

        Sanctum::actingAs($this->owner);
        $id = $this->withHeaders($h)->postJson('/api/v1/sales-receipts', $payload)->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');
        $this->withHeaders($h)->getJson("/api/v1/sales-receipts/open-invoices?contact_id={$this->customer}&nominal=5550000")
            ->assertOk()->assertJsonPath('data.saran_alokasi.0.invoice_id', $faktur);
        $this->withHeaders($h)->postJson("/api/v1/documents/sales_receipt/{$id}/post")->assertOk()->assertJsonPath('data.nomor', 'RC/2026/03/00001');
        $this->withHeaders($h)->getJson("/api/v1/sales-receipts/{$id}")->assertOk()->assertJsonPath('data.status', 'posted')->assertJsonCount(1, 'data.alokasi');

        Sanctum::actingAs($kasir); // Kasir: boleh membuat draft Penerimaan Penjualan, tetapi bukan void
        $this->withHeaders($h)->getJson('/api/v1/sales-receipts')->assertOk();
        $this->withHeaders($h)->postJson('/api/v1/sales-receipts', $payload)->assertCreated();
        $this->withHeaders($h)->postJson("/api/v1/documents/sales_receipt/{$id}/void", ['alasan' => 'x'])->assertForbidden();
    }
}
