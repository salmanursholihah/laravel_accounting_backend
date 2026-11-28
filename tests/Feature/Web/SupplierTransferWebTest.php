<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\BankAccount;
use App\Models\Company;
use App\Models\SupplierTransfer;
use App\Models\User;
use App\Services\CashBank\BankAccounts\BankAccountService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Purchasing\Suppliers\SupplierService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Panel Web Transfer Pemasok (/panel/kas-bank/transfer-pemasok): Dr Utang Usaha . Dr Beban Admin Bank . Cr Bank.
 * Memerlukan MySQL asli. Jalankan: php artisan test --filter=SupplierTransferWebTest
 */
class SupplierTransferWebTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Company $co;
    private BankAccount $bca;
    private int $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        $this->co = app(CreateCompany::class)->handle($this->owner, [
            'nama' => 'PT Transfer ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang',
        ]);
        $this->in(function () {
            $akun = (int) Account::query()->where('kode', '1-1120')->value('id');
            $this->bca = app(BankAccountService::class)->create(['account_id' => $akun, 'nama_bank' => 'BCA', 'no_rekening' => '123'], $this->owner);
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

    private function payload(array $over = []): array
    {
        return $over + [
            'tanggal' => '2026-11-17', 'contact_id' => $this->supplier, 'bank_account_id' => $this->bca->id,
            'rekening_tujuan_pemasok' => '9876543210', 'nominal' => '1000000', 'biaya_admin' => '2500', 'memo' => 'Bayar tagihan',
        ];
    }

    private function buat(): SupplierTransfer
    {
        $this->web()->post('/panel/kas-bank/transfer-pemasok', $this->payload())->assertSessionHasNoErrors();

        return $this->in(fn () => SupplierTransfer::query()->firstOrFail());
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/kas-bank/transfer-pemasok')->assertRedirect(route('web.login'));
    }

    public function test_daftar_dan_formulir_tampil(): void
    {
        $this->web()->get('/panel/kas-bank/transfer-pemasok')->assertOk()->assertSee('Transfer Pemasok');
        $this->web()->get('/panel/kas-bank/transfer-pemasok/baru')->assertOk()->assertSee('Rekening tujuan pemasok')->assertSee('PT Pemasok Jaya');
    }

    public function test_validasi_nominal_dan_pemasok(): void
    {
        $this->web()->post('/panel/kas-bank/transfer-pemasok', $this->payload(['nominal' => 'abc']))->assertSessionHasErrors('nominal');
        $this->web()->post('/panel/kas-bank/transfer-pemasok', $this->payload(['nominal' => '0']))->assertSessionHasErrors('form');
        $this->web()->post('/panel/kas-bank/transfer-pemasok', $this->payload(['contact_id' => 999999]))->assertSessionHasErrors('form');
        $this->assertSame(0, $this->in(fn () => SupplierTransfer::query()->count()));
    }

    public function test_dibuat_sebagai_draft_lalu_diubah(): void
    {
        $t = $this->buat();
        $this->assertSame('draft', $t->status);
        $this->web()->get("/panel/kas-bank/transfer-pemasok/{$t->id}")->assertOk()->assertSee('PT Pemasok Jaya')->assertSee('9876543210');
        $this->web()->put("/panel/kas-bank/transfer-pemasok/{$t->id}", $this->payload(['nominal' => '2000000', 'version' => $t->version]))->assertSessionHasNoErrors();
        $this->assertSame('2000000.0000', (string) $this->in(fn () => SupplierTransfer::query()->find($t->id))->nominal);
    }

    public function test_posting_membuat_jurnal_seimbang_dan_void_membalik(): void
    {
        $t = $this->buat();
        $this->web()->post("/panel/kas-bank/transfer-pemasok/{$t->id}/posting")->assertSessionHas('success');

        $t = $this->in(fn () => SupplierTransfer::query()->findOrFail($t->id));
        $this->assertSame('posted', $t->status);
        $this->assertStringStartsWith('TP', (string) $t->nomor);
        $this->assertNotNull($t->journal_id);

        $lines = DB::table('journal_lines')->where('journal_id', $t->journal_id)->get();
        $this->assertEqualsWithDelta(1002500.0, (float) $lines->sum('debit'), 0.001);
        $this->assertEqualsWithDelta(1002500.0, (float) $lines->sum('kredit'), 0.001);
        $this->assertEqualsWithDelta(1002500.0, (float) $lines->where('account_id', $this->bca->account_id)->sum('kredit'), 0.001);
        $this->assertEqualsWithDelta(1000000.0, (float) $lines->where('contact_id', $this->supplier)->sum('debit'), 0.001);

        $this->web()->post("/panel/kas-bank/transfer-pemasok/{$t->id}/void", ['alasan' => 'Salah input'])->assertSessionHas('success');
        $this->assertSame('void', $this->in(fn () => SupplierTransfer::query()->findOrFail($t->id))->status);
    }

    public function test_dokumen_posted_tidak_bisa_dihapus(): void
    {
        $t = $this->buat();
        $this->web()->post("/panel/kas-bank/transfer-pemasok/{$t->id}/posting")->assertSessionHas('success');
        $this->web()->delete("/panel/kas-bank/transfer-pemasok/{$t->id}")->assertSessionHas('error');
        $this->assertSame(1, $this->in(fn () => SupplierTransfer::query()->count()));
    }

    public function test_menu_menampilkan_transfer_pemasok(): void
    {
        $this->web()->get(route('web.dashboard'))->assertSee('Transfer Pemasok');
    }
}
