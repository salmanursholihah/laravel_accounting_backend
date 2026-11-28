<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\BankAccount;
use App\Models\Company;
use App\Models\User;
use App\Services\Accounting\Posting\PostingOrchestrator;
use App\Services\CashBank\BankAccounts\BankAccountService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Purchasing\Suppliers\SupplierService;
use App\Services\Sales\Customers\CustomerService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Panel Web dokumen alokasi (batch dokumen 4): Penerimaan Penjualan, Pembayaran Pembelian, Uang Muka Penjualan, Uang Muka Pembelian.
 * Jalankan: php artisan test --filter=AllocationDocumentWebTest
 */
class AllocationDocumentWebTest extends TestCase
{
    use RefreshDatabase;

    private const PATHS = [
        'sales_receipt' => 'penjualan/penerimaan-penjualan', 'purchase_payment' => 'pembelian/pembayaran-pembelian',
        'sales_down_payment' => 'penjualan/uang-muka', 'purchase_down_payment' => 'pembelian/uang-muka',
    ];

    private User $owner;
    private Company $co;
    private BankAccount $bca;
    private int $customer;
    private int $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        $this->co = app(CreateCompany::class)->handle($this->owner, [
            'nama' => 'PT Alokasi ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang',
        ]);
        $this->in(function () {
            $akun = (int) Account::query()->where('kode', '1-1120')->value('id');
            $this->bca = app(BankAccountService::class)->create(['account_id' => $akun, 'nama_bank' => 'BCA', 'no_rekening' => '123'], $this->owner);
            $this->customer = (int) app(CustomerService::class)->create(['kode' => 'C-0001', 'nama' => 'CV Sinar Jaya'], $this->owner)['contact_id'];
            $this->supplier = (int) app(SupplierService::class)->create(['kode' => 'S-0001', 'nama' => 'PT Pemasok Jaya'], $this->owner)['contact_id'];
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

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/' . self::PATHS['sales_receipt'])->assertRedirect(route('web.login'));
    }

    public function test_semua_halaman_daftar_dan_form_tampil(): void
    {
        foreach (self::PATHS as $path) {
            $this->web()->get("/panel/{$path}")->assertOk();
            $this->web()->get("/panel/{$path}/baru")->assertOk();
        }
    }

    public function test_uang_muka_penjualan_draft_posting_dan_void(): void
    {
        $m = \App\Models\SalesDownPayment::class;
        $this->web()->post('/panel/' . self::PATHS['sales_down_payment'], [
            'tanggal' => '2026-11-17', 'contact_id' => $this->customer, 'rekening' => $this->bca->id, 'nominal' => '2500000', 'memo' => 'DP', 'sales_order_id' => '',
        ])->assertSessionHasNoErrors();
        $d = $this->in(fn () => $m::query()->orderByDesc('id')->firstOrFail());
        $this->assertSame('draft', $d->status);
        $this->web()->get('/panel/' . self::PATHS['sales_down_payment'] . "/{$d->id}")->assertOk()->assertSee('Posting');

        $this->web()->post('/panel/' . self::PATHS['sales_down_payment'] . "/{$d->id}/posting")->assertSessionHas('success');
        $d = $this->in(fn () => $m::query()->findOrFail($d->id));
        $this->assertSame('posted', $d->status);

        $this->web()->post('/panel/' . self::PATHS['sales_down_payment'] . "/{$d->id}/void", ['alasan' => 'Salah input'])->assertSessionHas('success');
        $this->assertSame('void', $this->in(fn () => $m::query()->findOrFail($d->id))->status);
    }

    public function test_uang_muka_pembelian_draft_dan_hapus(): void
    {
        $m = \App\Models\PurchaseDownPayment::class;
        $this->web()->post('/panel/' . self::PATHS['purchase_down_payment'], [
            'tanggal' => '2026-11-17', 'contact_id' => $this->supplier, 'rekening' => $this->bca->id, 'nominal' => '1000000', 'purchase_order_id' => '',
        ])->assertSessionHasNoErrors();
        $d = $this->in(fn () => $m::query()->orderByDesc('id')->firstOrFail());
        $this->web()->delete('/panel/' . self::PATHS['purchase_down_payment'] . "/{$d->id}")->assertRedirect();
        $this->assertSame(0, $this->in(fn () => $m::query()->count()));
    }

    public function test_penerimaan_penjualan_tanpa_faktur_tersimpan_sebagai_draft_alokasi_otomatis(): void
    {
        $m = \App\Models\SalesReceipt::class;
        $this->web()->post('/panel/' . self::PATHS['sales_receipt'], [
            'tanggal' => '2026-11-17', 'contact_id' => $this->customer, 'rekening' => $this->bca->id, 'nominal' => '750000',
            'allocations' => [['sales_invoice_id' => '1', 'nominal' => '']],
        ])->assertSessionHasNoErrors();
        $d = $this->in(fn () => $m::query()->orderByDesc('id')->firstOrFail());
        $this->assertSame('draft', $d->status);
        $this->web()->get('/panel/' . self::PATHS['sales_receipt'] . "/{$d->id}")->assertOk()->assertSee('otomatis');
        $this->web()->get('/panel/' . self::PATHS['sales_receipt'] . "/{$d->id}/ubah")->assertOk();
    }

    public function test_pembayaran_pembelian_draft_tampil_di_daftar(): void
    {
        $this->web()->post('/panel/' . self::PATHS['purchase_payment'], [
            'tanggal' => '2026-11-17', 'contact_id' => $this->supplier, 'rekening' => $this->bca->id, 'nominal' => '300000',
        ])->assertSessionHasNoErrors();
        $this->web()->get('/panel/' . self::PATHS['purchase_payment'])->assertOk()->assertSee('Draft');
    }
}
