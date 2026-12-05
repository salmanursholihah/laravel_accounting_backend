<?php

namespace Tests\Feature\Integration;

use App\Models\BankAccount;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts\AccountService;
use App\Services\Accounting\Posting\PostingOrchestrator;
use App\Services\CashBank\BankAccounts\BankAccountService;
use App\Services\Integration\IntegrationConfigService;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Sales\Customers\CustomerService;
use App\Services\Sales\Invoices\SalesInvoiceService;
use App\Services\Stock\Ledger\StockLedgerService;
use App\Services\Stock\Masters\StockMasterService;
use App\Services\Accounting\Tax\TaxCodeService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regresi A2: webhook Midtrans memposting Penerimaan Penjualan lewat runAs() tanpa request/sesi.
 * Sebelumnya runAs() tidak memasang keanggotaan, PermissionChecker::grant() selalu null, dan setiap pembayaran lunas
 * berakhir "perlu_tinjauan". Tes ini memakai FAKTUR ASLI (bukan FK dimatikan) sehingga jalur lunas benar-benar teruji.
 * Memerlukan MySQL asli. Jalankan: php artisan test --filter=MidtransAutoPostingTest
 */
class MidtransAutoPostingTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER_KEY = 'SB-Mid-server-TESTKEY1234';

    private User $owner;
    private Company $co;
    private int $invoiceId;
    private string $total;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);

        $this->owner = User::factory()->create();
        $this->co = app(CreateCompany::class)->handle($this->owner, [
            'nama' => 'PT Bayar ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang',
        ]);
        $this->actAs($this->owner);

        $m = app(StockMasterService::class);
        $unit = (int) $m->create('units', ['kode' => 'PCS', 'nama' => 'Pcs'], $this->owner)->id;
        $gudang = (int) $m->create('warehouses', ['kode' => 'GU', 'nama' => 'Gudang Utama', 'is_default' => true], $this->owner)->id;
        $item = (int) $m->create('items', [
            'kode' => 'BRS-5', 'nama' => 'Beras 5kg', 'unit_id' => $unit, 'harga_jual' => '1000000',
            'tax_code_jual_id' => app(TaxCodeService::class)->resolveByKode('PPN', '2026-03-10')->id,
        ], $this->owner)->id;
        $customer = (int) app(CustomerService::class)->create(['kode' => 'C-0001', 'nama' => 'CV Sinar Jaya'], $this->owner)['contact_id'];
        app(StockLedgerService::class)->apply('uji_beli', 1, '2026-03-01', [['item_id' => $item, 'warehouse_id' => $gudang, 'arah' => 'in', 'qty' => '10', 'harga_satuan' => '600000']]);

        $this->invoiceId = (int) app(SalesInvoiceService::class)->create([
            'tanggal' => '2026-03-10', 'contact_id' => $customer, 'lines' => [['item_id' => $item, 'qty' => '1']],
        ], $this->owner)->id;
        app(PostingOrchestrator::class)->post('sales_invoice', $this->invoiceId, $this->owner);
        $this->total = (string) DB::table('sales_invoices')->where('id', $this->invoiceId)->value('total');

        $bank = $this->bank();
        app(IntegrationConfigService::class)->save([
            'mode' => 'sandbox', 'status' => 'aktif', 'bank_account_id' => $bank->id, 'server_key' => self::SERVER_KEY, 'client_key' => 'SB-Mid-client-TESTKEY5678',
        ]);
    }

    private function actAs(User $u): void
    {
        app(CurrentCompany::class)->set($this->co, CompanyUser::where(['company_id' => $this->co->id, 'user_id' => $u->id])->firstOrFail());
        app(PermissionChecker::class)->flush();
    }

    /** Meniru webhook publik: tidak ada request/sesi, konteks perusahaan kosong. */
    private function noContext(): void
    {
        app(CurrentCompany::class)->clear();
        app(PermissionChecker::class)->flush();
    }

    private function bank(): BankAccount
    {
        $a = app(AccountService::class)->create(['kode' => 'T-BNK' . uniqid(), 'nama' => 'Bank Uji', 'tipe' => 'asset', 'sub_tipe' => 'cash_bank'], $this->owner);

        return app(BankAccountService::class)->create(['account_id' => $a->id, 'nama_bank' => 'BCA'], $this->owner);
    }

    private function trx(string $order): int
    {
        return (int) DB::table('payment_gateway_transactions')->insertGetId([
            'company_id' => $this->co->id, 'provider' => 'midtrans', 'order_id' => $order, 'sales_invoice_id' => $this->invoiceId,
            'nominal' => $this->total, 'status' => 'pending', 'payment_url' => 'https://pay.test/' . $order,
            'created_by' => $this->owner->getKey(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function settlement(string $order): array
    {
        $gross = number_format((float) $this->total, 2, '.', '');

        return [
            'order_id' => $order, 'transaction_status' => 'settlement', 'status_code' => '200', 'gross_amount' => $gross,
            'signature_key' => hash('sha512', $order . '200' . $gross . self::SERVER_KEY), 'transaction_id' => 'tx-' . $order, 'payment_type' => 'bank_transfer',
        ];
    }

    public function test_webhook_lunas_membuat_dan_memposting_penerimaan_dan_melunasi_faktur(): void
    {
        $id = $this->trx('INV-LUNAS-0001');
        $this->noContext();

        $this->postJson('/api/v1/webhooks/midtrans', $this->settlement('INV-LUNAS-0001'))->assertOk()->assertJsonPath('message', 'lunas');

        $t = DB::table('payment_gateway_transactions')->find($id);
        $this->assertSame('paid', $t->status, 'Error: ' . ($t->error ?? '-'));
        $this->assertNull($t->error);
        $this->assertNotNull($t->sales_receipt_id);
        $this->assertSame('posted', DB::table('sales_receipts')->where('id', $t->sales_receipt_id)->value('status'));
        $this->assertSame(0, bccomp('0', (string) DB::table('sales_invoices')->where('id', $this->invoiceId)->value('sisa_tagihan'), 4));
        $this->assertSame('done', DB::table('webhook_events')->where('provider', 'midtrans')->value('status_proses'));
    }

    public function test_webhook_lunas_dikirim_ulang_tidak_membuat_penerimaan_ganda(): void
    {
        $this->trx('INV-LUNAS-0002');
        $this->noContext();
        $p = $this->settlement('INV-LUNAS-0002');

        $this->postJson('/api/v1/webhooks/midtrans', $p)->assertOk()->assertJsonPath('message', 'lunas');
        $this->postJson('/api/v1/webhooks/midtrans', $p)->assertOk()->assertJsonPath('message', 'sudah diproses');

        $this->assertSame(1, DB::table('sales_receipts')->where('company_id', $this->co->id)->where('status', 'posted')->count());
    }

    public function test_pembuat_link_tanpa_keanggotaan_aktif_tetap_ditolak_dan_masuk_perlu_tinjauan(): void
    {
        $id = $this->trx('INV-LUNAS-0003');
        CompanyUser::where(['company_id' => $this->co->id, 'user_id' => $this->owner->id])->update(['status' => 'inactive']);
        $this->noContext();

        $this->postJson('/api/v1/webhooks/midtrans', $this->settlement('INV-LUNAS-0003'))->assertOk()->assertJsonPath('message', 'gagal');

        $t = DB::table('payment_gateway_transactions')->find($id);
        $this->assertSame('perlu_tinjauan', $t->status);
        $this->assertNotEmpty($t->error);
        $this->assertSame(0, DB::table('sales_receipts')->where('company_id', $this->co->id)->where('status', 'posted')->count());
    }

    public function test_run_as_tanpa_acting_as_tidak_punya_keanggotaan_dan_konteks_dipulihkan(): void
    {
        $cur = app(CurrentCompany::class);
        $this->noContext();

        $cur->runAs($this->co, function () use ($cur) {
            $this->assertNull($cur->membership());
            $this->assertFalse(app(PermissionChecker::class)->can($this->owner, 'faktur_penjualan', 'post'));
        });
        $this->assertFalse($cur->has());

        $cur->runAs($this->co, function () use ($cur) {
            $this->assertSame((int) $this->owner->id, (int) $cur->membership()?->user_id);
            $this->assertTrue(app(PermissionChecker::class)->can($this->owner, 'faktur_penjualan', 'post'));
        }, $this->owner);
        $this->assertFalse($cur->has());
        $this->assertNull($cur->membership());
    }
}
