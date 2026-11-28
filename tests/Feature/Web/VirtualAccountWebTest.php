<?php

namespace Tests\Feature\Web;

use App\Models\BankAccount;
use App\Models\Company;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts\AccountService;
use App\Services\CashBank\BankAccounts\BankAccountService;
use App\Services\Integration\IntegrationConfigService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * Panel Web Virtual Account dan QRIS Midtrans (/panel/kas-bank/virtual-account). Memerlukan MySQL asli. Midtrans dipalsukan dengan Http::fake.
 * Jalankan: php artisan test --filter=VirtualAccountWebTest
 */
class VirtualAccountWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    private const SERVER_KEY = 'SB-Mid-server-TESTKEY1234';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function aktif(Company $c): void
    {
        $a = $this->in($c, fn () => app(AccountService::class)->create(['kode' => 'T-BNK' . uniqid(), 'nama' => 'Bank Uji', 'tipe' => 'asset', 'sub_tipe' => 'cash_bank'], $this->owner));
        /** @var BankAccount $b */
        $b = $this->in($c, fn () => app(BankAccountService::class)->create(['account_id' => $a->id, 'nama_bank' => 'BCA'], $this->owner));
        $this->in($c, fn () => app(IntegrationConfigService::class)->save([
            'mode' => 'sandbox', 'status' => 'aktif', 'bank_account_id' => $b->id, 'server_key' => self::SERVER_KEY, 'client_key' => 'SB-Mid-client-TESTKEY5678',
        ]));
    }

    private function faktur(Company $c, string $status = 'posted', string $sisa = '1110000', string $nomor = 'SI-0001'): int
    {
        return (int) DB::table('sales_invoices')->insertGetId([
            'public_id' => (string) Str::ulid(), 'company_id' => $c->id, 'nomor' => $nomor, 'tanggal' => '2026-02-01', 'status' => $status,
            'dpp' => '1000000', 'total_pajak' => '110000', 'total' => '1110000', 'sisa_tagihan' => $sisa, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function fakeVa(string $va = '81234567890'): void
    {
        Http::fake(['https://api.sandbox.midtrans.com/v2/charge' => Http::response([
            'status_code' => '201', 'status_message' => 'Success', 'transaction_id' => 'tx-1', 'transaction_status' => 'pending',
            'va_numbers' => [['bank' => 'bca', 'va_number' => $va]], 'expiry_time' => '2099-01-01 00:00:00',
        ], 201)]);
    }

    private function buat(Company $c, int $faktur, string $channel = 'va', ?string $bank = 'bca')
    {
        return $this->as($this->owner, $c)->post(route('web.cashbank.va.store'), ['sales_invoice_id' => $faktur, 'channel' => $channel, 'bank' => $bank]);
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/kas-bank/virtual-account')->assertRedirect(route('web.login'));
    }

    public function test_buat_virtual_account_tercatat_di_transaksi_dan_daftar_va(): void
    {
        $c = $this->company();
        $this->aktif($c);
        $id = $this->faktur($c);
        $this->fakeVa();

        $this->buat($c, $id)->assertRedirect()->assertSessionHas('success');

        $t = DB::table('payment_gateway_transactions')->where('company_id', $c->id)->first();
        $this->assertSame('va', $t->channel);
        $this->assertSame('81234567890', $t->va_number);
        $this->assertSame('pending', $t->status);
        $this->assertSame('1110000.0000', (string) $t->nominal);
        $this->assertDatabaseHas('virtual_accounts', ['company_id' => $c->id, 'provider' => 'midtrans-bca', 'nomor_va' => '81234567890', 'status' => 'aktif']);

        Http::assertSent(fn ($r) => $r['payment_type'] === 'bank_transfer' && $r['bank_transfer']['bank'] === 'bca' && (int) $r['transaction_details']['gross_amount'] === 1110000);
        $this->as($this->owner, $c)->get(route('web.cashbank.va.index'))->assertOk()->assertSee('81234567890')->assertSee('SI-0001');
        $this->as($this->owner, $c)->get(route('web.cashbank.va.show', $t->id))->assertOk()->assertSee('81234567890');
    }

    public function test_buat_qris_menyimpan_kode_qr(): void
    {
        $c = $this->company();
        $this->aktif($c);
        $id = $this->faktur($c);
        Http::fake(['https://api.sandbox.midtrans.com/v2/charge' => Http::response([
            'status_code' => '201', 'transaction_id' => 'tx-q', 'qr_string' => '00020101021226QRTEST',
            'actions' => [['name' => 'generate-qr-code', 'method' => 'GET', 'url' => 'https://qr.test/q.png']], 'expiry_time' => '2099-01-01 00:00:00',
        ], 201)]);

        $this->buat($c, $id, 'qris', null)->assertSessionHas('success');

        $t = DB::table('payment_gateway_transactions')->where('company_id', $c->id)->first();
        $this->assertSame('qris', $t->channel);
        $this->assertSame('00020101021226QRTEST', $t->qr_string);
        Http::assertSent(fn ($r) => $r['payment_type'] === 'qris');
        $this->assertDatabaseCount('virtual_accounts', 0);
        $this->as($this->owner, $c)->get(route('web.cashbank.va.show', $t->id))->assertOk()->assertSee('https://qr.test/q.png', false);
    }

    public function test_tagihan_pending_yang_sama_dipakai_ulang(): void
    {
        $c = $this->company();
        $this->aktif($c);
        $id = $this->faktur($c);
        $this->fakeVa();

        $this->buat($c, $id);
        $this->buat($c, $id);

        $this->assertSame(1, DB::table('payment_gateway_transactions')->where('company_id', $c->id)->count());
        Http::assertSentCount(1);
    }

    public function test_faktur_draft_atau_lunas_dan_nominal_pecahan_ditolak(): void
    {
        $c = $this->company();
        $this->aktif($c);
        Http::fake();

        $this->buat($c, $this->faktur($c, 'draft', '1110000', 'SI-D'))->assertSessionHasErrors('form');
        $this->buat($c, $this->faktur($c, 'posted', '0', 'SI-L'))->assertSessionHasErrors('form');
        $this->buat($c, $this->faktur($c, 'posted', '1000.50', 'SI-P'))->assertSessionHasErrors('form');

        Http::assertNothingSent();
        $this->assertDatabaseCount('payment_gateway_transactions', 0);
    }

    public function test_penolakan_midtrans_ditampilkan_dan_tidak_menyimpan(): void
    {
        $c = $this->company();
        $this->aktif($c);
        $id = $this->faktur($c);
        Http::fake(['https://api.sandbox.midtrans.com/v2/charge' => Http::response(['status_code' => '402', 'status_message' => 'Payment channel is not activated.'], 200)]);

        $this->buat($c, $id)->assertSessionHasErrors('form');

        $this->assertDatabaseCount('payment_gateway_transactions', 0);
        $this->assertDatabaseCount('virtual_accounts', 0);
    }

    public function test_integrasi_belum_aktif_ditolak(): void
    {
        $c = $this->company();
        $id = $this->faktur($c);
        Http::fake();

        $this->buat($c, $id)->assertSessionHasErrors('form');
        Http::assertNothingSent();
    }

    public function test_validasi_bank_wajib_untuk_va(): void
    {
        $c = $this->company();
        $this->aktif($c);

        $this->buat($c, $this->faktur($c), 'va', null)->assertSessionHasErrors('bank');
        $this->buat($c, $this->faktur($c, 'posted', '1110000', 'SI-2'), 'va', 'bank_palsu')->assertSessionHasErrors('bank');
    }

    public function test_webhook_kedaluwarsa_menandai_va_kedaluwarsa(): void
    {
        $c = $this->company();
        $this->aktif($c);
        $this->fakeVa('81299990000');
        $this->buat($c, $this->faktur($c));
        $order = (string) DB::table('payment_gateway_transactions')->where('company_id', $c->id)->value('order_id');
        $gross = '1110000.00';

        $this->postJson('/api/v1/webhooks/midtrans', [
            'order_id' => $order, 'transaction_status' => 'expire', 'status_code' => '202', 'gross_amount' => $gross, 'transaction_id' => 'tx-1', 'payment_type' => 'bank_transfer',
            'signature_key' => hash('sha512', $order . '202' . $gross . self::SERVER_KEY),
        ])->assertOk();

        $this->assertDatabaseHas('payment_gateway_transactions', ['order_id' => $order, 'status' => 'expire']);
        $this->assertDatabaseHas('virtual_accounts', ['nomor_va' => '81299990000', 'status' => 'kedaluwarsa']);
    }

    public function test_daftar_hanya_milik_perusahaan_sendiri_dan_hak_akses(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $this->aktif($a);
        $this->fakeVa('81200000001');
        $this->buat($a, $this->faktur($a));
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('payment_gateway_transactions')->insert([
            'company_id' => $b->id, 'provider' => 'midtrans', 'order_id' => 'INV9-RAHASIA9', 'sales_invoice_id' => 999001, 'nominal' => '1000', 'status' => 'pending',
            'channel' => 'va', 'bank' => 'bca', 'va_number' => '81299999999', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $this->as($this->owner, $a)->get(route('web.cashbank.va.index'))->assertOk()->assertSee('81200000001')->assertDontSee('81299999999');

        $kasir = $this->anggota($a, 'Kasir');
        $this->as($kasir, $a)->get(route('web.cashbank.va.index'))->assertForbidden();
    }

    public function test_menu_menampilkan_virtual_account(): void
    {
        $c = $this->company();
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertSee('SmartLink Virtual Account');
    }
}
