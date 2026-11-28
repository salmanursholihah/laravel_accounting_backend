<?php

namespace Tests\Feature\Web;

use App\Models\BankAccount;
use App\Models\Company;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts\AccountService;
use App\Services\CashBank\BankAccounts\BankAccountService;
use App\Services\Integration\IntegrationConfigService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Panel Web SmartLink e-Payment (/panel/kas-bank/e-payment) dan keselarasan skema Midtrans. Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=EPaymentWebTest
 * Transaksi diuji tanpa faktur asli (FK dimatikan sesaat); pembayaran lunas sengaja berakhir "perlu_tinjauan".
 */
class EPaymentWebTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER_KEY = 'SB-Mid-server-TESTKEY1234';

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function company(?User $owner = null): Company
    {
        return app(CreateCompany::class)->handle($owner ?? $this->owner, [
            'nama' => 'PT Pay ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01',
        ]);
    }

    private function as(User $u, Company $c): static
    {
        return $this->actingAs($u, 'web')->withSession(['active_company' => $c->public_id]);
    }

    private function in(Company $c, callable $fn): mixed
    {
        return app(CurrentCompany::class)->runAs($c, $fn);
    }

    private function bank(Company $c, ?User $by = null): BankAccount
    {
        $by ??= $this->owner;
        $a = $this->in($c, fn () => app(AccountService::class)->create(['kode' => 'T-BNK' . uniqid(), 'nama' => 'Bank Uji', 'tipe' => 'asset', 'sub_tipe' => 'cash_bank'], $by));

        return $this->in($c, fn () => app(BankAccountService::class)->create(['account_id' => $a->id, 'nama_bank' => 'BCA'], $by));
    }

    private function activate(Company $c, BankAccount $b, ?User $by = null): void
    {
        $this->in($c, fn () => app(IntegrationConfigService::class)->save([
            'mode' => 'sandbox', 'status' => 'aktif', 'bank_account_id' => $b->id, 'server_key' => self::SERVER_KEY, 'client_key' => 'SB-Mid-client-TESTKEY5678',
        ]));
    }

    private function trx(Company $c, string $order, string $status = 'pending'): int
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        $id = DB::table('payment_gateway_transactions')->insertGetId([
            'company_id' => $c->id, 'provider' => 'midtrans', 'order_id' => $order, 'sales_invoice_id' => 999001, 'nominal' => '150000',
            'status' => $status, 'payment_url' => 'https://pay.test/' . $order, 'created_by' => $this->owner->getKey(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        return $id;
    }

    private function statusPayload(string $order, string $status): array
    {
        $gross = '150000.00';

        return [
            'order_id' => $order, 'transaction_status' => $status, 'status_code' => '200', 'gross_amount' => $gross,
            'signature_key' => hash('sha512', $order . '200' . $gross . self::SERVER_KEY), 'transaction_id' => 'tx-' . $order, 'payment_type' => 'bank_transfer',
        ];
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/kas-bank/e-payment')->assertRedirect(route('web.login'));
    }

    public function test_halaman_tampil_dengan_url_notifikasi_dan_status_nonaktif(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->get(route('web.cashbank.epayment.index'))->assertOk()
            ->assertSee('/api/v1/webhooks/midtrans')->assertSee('Belum ada transaksi');
    }

    public function test_simpan_konfigurasi_mengenkripsi_kunci(): void
    {
        $c = $this->company();
        $b = $this->bank($c);

        $this->as($this->owner, $c)->put(route('web.cashbank.epayment.config'), [
            'mode' => 'sandbox', 'status' => 'aktif', 'bank_account_id' => $b->id, 'server_key' => self::SERVER_KEY, 'client_key' => 'SB-Mid-client-TESTKEY5678',
        ])->assertRedirect(route('web.cashbank.epayment.index'))->assertSessionHas('success');

        $row = DB::table('integration_configs')->where('company_id', $c->id)->where('provider', 'midtrans')->first();
        $this->assertSame('aktif', $row->status);
        $this->assertSame((int) $b->id, (int) $row->bank_account_id);
        $this->assertStringNotContainsString(self::SERVER_KEY, (string) $row->kredensial_terenkripsi);
        $this->assertSame(self::SERVER_KEY, app(IntegrationConfigService::class)->creds($c->id)['server_key']);
        $this->as($this->owner, $c)->get(route('web.cashbank.epayment.index'))->assertOk()->assertDontSee(self::SERVER_KEY);
    }

    public function test_kunci_yang_dikosongkan_tidak_mengubah_kunci_lama(): void
    {
        $c = $this->company();
        $b = $this->bank($c);
        $this->activate($c, $b);

        $this->as($this->owner, $c)->put(route('web.cashbank.epayment.config'), [
            'mode' => 'live', 'status' => 'aktif', 'bank_account_id' => $b->id, 'server_key' => '', 'client_key' => '',
        ])->assertSessionHas('success');

        $this->assertSame(self::SERVER_KEY, app(IntegrationConfigService::class)->creds($c->id)['server_key']);
        $this->assertDatabaseHas('integration_configs', ['company_id' => $c->id, 'provider' => 'midtrans', 'mode' => 'live']);
    }

    public function test_aktifkan_tanpa_server_key_dan_rekening_tidak_valid_ditolak(): void
    {
        $c = $this->company();
        $b = $this->bank($c);

        $this->as($this->owner, $c)->put(route('web.cashbank.epayment.config'), ['mode' => 'sandbox', 'status' => 'aktif', 'bank_account_id' => $b->id])
            ->assertSessionHasErrors('form');
        $this->as($this->owner, $c)->put(route('web.cashbank.epayment.config'), ['mode' => 'sandbox', 'status' => 'nonaktif', 'bank_account_id' => 999999])
            ->assertSessionHasErrors('form');
        $this->assertDatabaseMissing('integration_configs', ['company_id' => $c->id]);
    }

    public function test_validasi_mode_status_dan_rekening_wajib(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->put(route('web.cashbank.epayment.config'), ['mode' => 'ngawur'])
            ->assertSessionHasErrors(['mode', 'status', 'bank_account_id']);
    }

    public function test_daftar_transaksi_hanya_milik_perusahaan_sendiri(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $this->trx($a, 'INV1-AAAA1111');
        $this->trx($b, 'INV2-RAHASIA9');

        $this->as($this->owner, $a)->get(route('web.cashbank.epayment.index'))->assertOk()->assertSee('INV1-AAAA1111')->assertDontSee('INV2-RAHASIA9');
    }

    public function test_sinkron_status_kedaluwarsa_mengubah_transaksi(): void
    {
        $c = $this->company();
        $this->activate($c, $this->bank($c));
        $id = $this->trx($c, 'INV1-EXPIRE01');
        Http::fake(['https://api.sandbox.midtrans.com/*' => Http::response($this->statusPayload('INV1-EXPIRE01', 'expire'))]);

        $this->as($this->owner, $c)->post(route('web.cashbank.epayment.sync', $id))->assertSessionHas('success');

        $this->assertDatabaseHas('payment_gateway_transactions', ['id' => $id, 'status' => 'expire']);
    }

    public function test_sinkron_lunas_tanpa_faktur_valid_menjadi_perlu_tinjauan(): void
    {
        $c = $this->company();
        $this->activate($c, $this->bank($c));
        $id = $this->trx($c, 'INV1-SETTLE01');
        Http::fake(['https://api.sandbox.midtrans.com/*' => Http::response($this->statusPayload('INV1-SETTLE01', 'settlement'))]);

        $this->as($this->owner, $c)->post(route('web.cashbank.epayment.sync', $id))->assertSessionHas('success');

        $t = DB::table('payment_gateway_transactions')->find($id);
        $this->assertSame('perlu_tinjauan', $t->status);
        $this->assertNotEmpty($t->error);
        $this->as($this->owner, $c)->get(route('web.cashbank.epayment.index'))->assertSee('Perlu tinjauan');
    }

    public function test_sinkron_ditolak_bila_integrasi_belum_aktif(): void
    {
        $c = $this->company();
        $id = $this->trx($c, 'INV1-NOCFG001');

        $this->as($this->owner, $c)->post(route('web.cashbank.epayment.sync', $id))->assertSessionHas('error');
        $this->assertDatabaseHas('payment_gateway_transactions', ['id' => $id, 'status' => 'pending']);
    }

    public function test_sinkron_transaksi_perusahaan_lain_404(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $idB = $this->trx($b, 'INV2-OTHER001');

        $this->as($this->owner, $a)->post(route('web.cashbank.epayment.sync', $idB))->assertNotFound();
        $this->assertDatabaseHas('payment_gateway_transactions', ['id' => $idB, 'status' => 'pending']);
    }

    public function test_webhook_publik_memperbarui_transaksi_dan_idempoten(): void
    {
        $c = $this->company();
        $this->activate($c, $this->bank($c));
        $id = $this->trx($c, 'INV1-HOOK0001');
        $payload = $this->statusPayload('INV1-HOOK0001', 'expire');

        $this->postJson('/api/v1/webhooks/midtrans', $payload)->assertOk();
        $this->assertDatabaseHas('payment_gateway_transactions', ['id' => $id, 'status' => 'expire']);
        $this->assertDatabaseHas('webhook_events', ['provider' => 'midtrans', 'status_event' => 'expire', 'status_proses' => 'done']);

        $this->postJson('/api/v1/webhooks/midtrans', $payload)->assertOk()->assertJsonPath('message', 'sudah diproses');
        $this->assertSame(1, DB::table('webhook_events')->where('provider', 'midtrans')->count());
    }

    public function test_webhook_dengan_tanda_tangan_salah_ditolak(): void
    {
        $c = $this->company();
        $this->activate($c, $this->bank($c));
        $this->trx($c, 'INV1-BADSIG01');
        $p = $this->statusPayload('INV1-BADSIG01', 'expire');
        $p['signature_key'] = 'salah';

        $this->postJson('/api/v1/webhooks/midtrans', $p)->assertStatus(403);
    }

    public function test_menu_menampilkan_e_payment(): void
    {
        $c = $this->company();
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertSee('SmartLink e-Payment');
    }
}
