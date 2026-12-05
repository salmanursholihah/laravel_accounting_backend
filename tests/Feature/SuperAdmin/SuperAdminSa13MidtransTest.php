<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\Company;
use App\Models\User;
use App\Services\Platform\Billing\SubscriptionBilling;
use App\Services\Platform\Plans\PlanResolver;
use App\Services\SuperAdmin\IntegrationAdminService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Web\Concerns\PanelTestHelpers;

/** SA-13 (bagian langganan): pilih paket, checkout Midtrans platform, webhook, aktivasi langganan, dan cek status. Midtrans selalu dipalsukan (Http::fake). */
class SuperAdminSa13MidtransTest extends SuperAdminTestCase
{
    use PanelTestHelpers;

    private const KEY = 'SB-Mid-server-TEST';

    private const HOOK = '/api/v1/webhooks/midtrans-platform';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['email' => 'owner@contoh.test'])->fresh();
        $this->admin = $this->makeAdmin('sa1@platform.test', false);
        $this->midtrans('aktif');
        DB::table('platform_plans')->where('kode', 'pro')->update(['harga_bulanan' => 150000, 'masa_aktif_hari' => 30]);
    }

    private function midtrans(string $status): void
    {
        app(IntegrationAdminService::class)->save($this->admin, 'midtrans', ['mode' => 'sandbox', 'status' => $status], ['server_key' => self::KEY, 'client_key' => 'SB-Mid-client-TEST'], [], 'Uji integrasi Midtrans');
    }

    private function plan(string $kode): object
    {
        return DB::table('platform_plans')->where('kode', $kode)->first();
    }

    private function paketBisnis(): object
    {
        DB::table('platform_plans')->insert([
            'kode' => 'bisnis', 'nama' => 'Bisnis', 'harga_bulanan' => 400000, 'masa_aktif_hari' => 30, 'features_json' => json_encode([]),
            'is_default' => false, 'is_active' => true, 'urutan' => 3, 'trial_days' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->plan('bisnis');
    }

    private function langganan(Company $c, object $plan, ?string $mulai, ?string $berakhir, string $status = 'active'): void
    {
        DB::table('company_subscriptions')->insert([
            'company_id' => $c->id, 'plan_id' => $plan->id, 'status' => $status, 'mulai_pada' => $mulai ?? now()->toDateString(), 'berakhir_pada' => $berakhir,
            'is_current' => true, 'jenis' => 'tetapkan', 'created_at' => now(),
        ]);
    }

    /** Tagihan langsung di database (tanpa memanggil Midtrans). */
    private function tagihan(Company $c, object $plan, string $status = 'pending'): object
    {
        $id = DB::table('platform_subscription_invoices')->insertGetId([
            'order_id' => 'SUB-' . $c->id . '-' . strtoupper(uniqid()), 'company_id' => $c->id, 'plan_id' => $plan->id, 'plan_kode' => $plan->kode, 'plan_nama' => $plan->nama,
            'jumlah' => (int) $plan->harga_bulanan, 'durasi_hari' => 30, 'status' => $status, 'payment_url' => 'https://bayar.test/x',
            'created_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('platform_subscription_invoices')->where('id', $id)->first();
    }

    private function notif(object $inv, string $status = 'settlement', array $extra = []): array
    {
        $gross = number_format((float) ($extra['_jumlah'] ?? $inv->jumlah), 2, '.', '');
        unset($extra['_jumlah']);

        return array_merge([
            'order_id' => $inv->order_id, 'status_code' => '200', 'gross_amount' => $gross,
            'signature_key' => hash('sha512', $inv->order_id . '200' . $gross . self::KEY),
            'transaction_status' => $status, 'transaction_id' => 'trx-' . $inv->id, 'payment_type' => 'bank_transfer', 'fraud_status' => 'accept',
        ], $extra);
    }

    private function fakeSnap(): void
    {
        Http::fake(['app.sandbox.midtrans.com/*' => Http::response(['token' => 'tok-123', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/tok-123'], 201)]);
    }

    public function test_checkout_ditolak_bila_midtrans_platform_nonaktif(): void
    {
        $this->midtrans('nonaktif');
        Http::fake();
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.subscription.checkout'), ['plan_id' => $this->plan('pro')->id])->assertSessionHasErrors('form');
        $this->assertSame(0, DB::table('platform_subscription_invoices')->count());
        Http::assertNothingSent();
    }

    public function test_owner_checkout_membuat_tagihan_dan_diarahkan_ke_midtrans(): void
    {
        $this->fakeSnap();
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.subscription.checkout'), ['plan_id' => $this->plan('pro')->id])
            ->assertRedirect('https://app.sandbox.midtrans.com/snap/v4/redirection/tok-123');

        $inv = DB::table('platform_subscription_invoices')->where('company_id', $c->id)->first();
        $this->assertSame('pending', $inv->status);
        $this->assertSame(150000, (int) $inv->jumlah);
        $this->assertSame('pro', $inv->plan_kode);
        $this->assertStringStartsWith('SUB-' . $c->id . '-', $inv->order_id);
        Http::assertSent(fn ($req) => str_contains($req->url(), 'app.sandbox.midtrans.com/snap/v1/transactions')
            && $req['transaction_details']['gross_amount'] === 150000
            && $req['transaction_details']['order_id'] === $inv->order_id);
        // langganan belum berubah sebelum dibayar
        $this->assertSame(0, DB::table('company_subscriptions')->where('company_id', $c->id)->count());
    }

    public function test_klik_ganda_memakai_tagihan_yang_sama(): void
    {
        $this->fakeSnap();
        $c = $this->company();
        $pro = $this->plan('pro')->id;

        $this->as($this->owner, $c)->post(route('web.subscription.checkout'), ['plan_id' => $pro]);
        $this->as($this->owner, $c)->post(route('web.subscription.checkout'), ['plan_id' => $pro])->assertRedirect('https://app.sandbox.midtrans.com/snap/v4/redirection/tok-123');

        $this->assertSame(1, DB::table('platform_subscription_invoices')->where('company_id', $c->id)->count());
        Http::assertSentCount(1);
    }

    public function test_hanya_owner_yang_boleh_membayar_tetapi_anggota_boleh_melihat(): void
    {
        $this->fakeSnap();
        $c = $this->company();
        $admin = $this->anggota($c, 'Admin');
        $kasir = $this->anggota($c, 'Kasir');

        $this->as($admin, $c)->post(route('web.subscription.checkout'), ['plan_id' => $this->plan('pro')->id])->assertSessionHasErrors('form');
        $this->assertSame(0, DB::table('platform_subscription_invoices')->count());

        $this->as($kasir, $c)->get(route('web.subscription.index'))->assertOk()->assertSee('Pro')->assertDontSee('Pilih & bayar');
        $this->as($this->owner, $c)->get(route('web.subscription.index'))->assertOk()->assertSee('Pilih & bayar');
    }

    public function test_paket_tanpa_harga_tidak_bisa_dibeli_online(): void
    {
        $this->fakeSnap();
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.subscription.checkout'), ['plan_id' => $this->plan('free')->id])->assertSessionHasErrors('form');
        $this->assertSame(0, DB::table('platform_subscription_invoices')->count());
    }

    public function test_penurunan_paket_ditolak_saat_checkout(): void
    {
        $this->fakeSnap();
        $c = $this->company();
        $this->langganan($c, $this->paketBisnis(), now()->subDays(5)->toDateString(), now()->addDays(25)->toDateString());

        $this->as($this->owner, $c)->post(route('web.subscription.checkout'), ['plan_id' => $this->plan('pro')->id])->assertSessionHasErrors('form');
        $this->assertSame(0, DB::table('platform_subscription_invoices')->count());
    }

    public function test_webhook_lunas_mengaktifkan_langganan_dan_tercatat_di_audit(): void
    {
        $c = $this->company();
        $inv = $this->tagihan($c, $this->plan('pro'));

        $this->postJson(self::HOOK, $this->notif($inv))->assertOk()->assertJsonPath('message', 'paid');

        $sub = DB::table('company_subscriptions')->where('company_id', $c->id)->where('is_current', true)->first();
        $this->assertSame($this->plan('pro')->id, (int) $sub->plan_id);
        $this->assertSame('active', $sub->status);
        $this->assertSame(now()->toDateString(), $sub->mulai_pada);
        $this->assertSame(now()->addDays(30)->toDateString(), $sub->berakhir_pada);
        $this->assertSame('tetapkan', $sub->jenis);
        $this->assertStringContainsString($inv->order_id, $sub->alasan);

        $after = DB::table('platform_subscription_invoices')->where('id', $inv->id)->first();
        $this->assertSame('paid', $after->status);
        $this->assertSame((int) $sub->id, (int) $after->subscription_id);
        $this->assertNotNull($after->dibayar_pada);
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'subscription.paid', 'target_id' => $c->id]);
        $this->assertSame('plan', app(PlanResolver::class)->for($c->id)['mode']);
    }

    public function test_webhook_ganda_tidak_memperpanjang_dua_kali(): void
    {
        $c = $this->company();
        $inv = $this->tagihan($c, $this->plan('pro'));

        $this->postJson(self::HOOK, $this->notif($inv))->assertJsonPath('message', 'paid');
        $this->postJson(self::HOOK, $this->notif($inv))->assertOk()->assertJsonPath('message', 'sudah diproses');

        $this->assertSame(1, DB::table('company_subscriptions')->where('company_id', $c->id)->count());
        $this->assertSame(1, DB::table('platform_audit_logs')->where('aksi', 'subscription.paid')->count());
    }

    public function test_tanda_tangan_salah_ditolak(): void
    {
        $c = $this->company();
        $inv = $this->tagihan($c, $this->plan('pro'));
        $p = $this->notif($inv);
        $p['signature_key'] = str_repeat('a', 128);

        $this->postJson(self::HOOK, $p)->assertStatus(403);
        $this->assertSame('pending', DB::table('platform_subscription_invoices')->where('id', $inv->id)->value('status'));
        $this->assertSame(0, DB::table('company_subscriptions')->where('company_id', $c->id)->count());
    }

    public function test_jumlah_tidak_cocok_ditolak_meski_tanda_tangan_benar(): void
    {
        $c = $this->company();
        $inv = $this->tagihan($c, $this->plan('pro'));

        $this->postJson(self::HOOK, $this->notif($inv, 'settlement', ['_jumlah' => 1000]))->assertStatus(422);
        $this->assertSame('pending', DB::table('platform_subscription_invoices')->where('id', $inv->id)->value('status'));
        $this->assertSame(0, DB::table('company_subscriptions')->where('company_id', $c->id)->count());
    }

    public function test_order_tidak_dikenal_dan_integrasi_nonaktif(): void
    {
        $c = $this->company();
        $inv = $this->tagihan($c, $this->plan('pro'));

        $this->postJson(self::HOOK, ['order_id' => 'SUB-TIDAK-ADA'])->assertStatus(404);

        $this->midtrans('nonaktif');
        $this->postJson(self::HOOK, $this->notif($inv))->assertStatus(503); // 503 agar Midtrans mengirim ulang
        $this->assertSame('pending', DB::table('platform_subscription_invoices')->where('id', $inv->id)->value('status'));
    }

    public function test_kedaluwarsa_batal_dan_ditolak_tidak_mengubah_langganan(): void
    {
        $c = $this->company();
        $peta = ['expire' => 'expired', 'cancel' => 'canceled', 'deny' => 'failed'];
        foreach ($peta as $dari => $ke) {
            $inv = $this->tagihan($c, $this->plan('pro'));
            $this->postJson(self::HOOK, $this->notif($inv, $dari))->assertOk()->assertJsonPath('message', $ke);
            $this->assertSame($ke, DB::table('platform_subscription_invoices')->where('id', $inv->id)->value('status'));
        }
        $inv = $this->tagihan($c, $this->plan('pro'));
        $this->postJson(self::HOOK, $this->notif($inv, 'pending'))->assertOk()->assertJsonPath('message', 'diabaikan');

        $this->assertSame(0, DB::table('company_subscriptions')->where('company_id', $c->id)->count());
        $this->assertSame(0, DB::table('platform_audit_logs')->where('aksi', 'subscription.paid')->count());
    }

    public function test_perpanjang_paket_yang_sama_menambah_dari_tanggal_berakhir(): void
    {
        $c = $this->company();
        $pro = $this->plan('pro');
        $this->langganan($c, $pro, now()->subDays(20)->toDateString(), now()->addDays(10)->toDateString());
        $inv = $this->tagihan($c, $pro);

        $this->postJson(self::HOOK, $this->notif($inv))->assertJsonPath('message', 'paid');

        $cur = DB::table('company_subscriptions')->where('company_id', $c->id)->where('is_current', true)->get();
        $this->assertCount(1, $cur);
        $this->assertSame(now()->addDays(40)->toDateString(), $cur[0]->berakhir_pada);
        $this->assertSame(now()->subDays(20)->toDateString(), $cur[0]->mulai_pada);
        $this->assertSame('perpanjang', $cur[0]->jenis);
        $this->assertSame(2, DB::table('company_subscriptions')->where('company_id', $c->id)->count()); // riwayat utuh
    }

    public function test_perpanjang_setelah_kedaluwarsa_mulai_dari_hari_ini(): void
    {
        $c = $this->company();
        $pro = $this->plan('pro');
        $this->langganan($c, $pro, now()->subDays(60)->toDateString(), now()->subDays(5)->toDateString());
        $inv = $this->tagihan($c, $pro);

        $this->postJson(self::HOOK, $this->notif($inv))->assertJsonPath('message', 'paid');

        $cur = DB::table('company_subscriptions')->where('company_id', $c->id)->where('is_current', true)->first();
        $this->assertSame(now()->toDateString(), $cur->mulai_pada);
        $this->assertSame(now()->addDays(30)->toDateString(), $cur->berakhir_pada);
    }

    public function test_naik_paket_dimulai_hari_ini(): void
    {
        $c = $this->company();
        $this->langganan($c, $this->plan('free'), now()->subDays(100)->toDateString(), null);
        $inv = $this->tagihan($c, $this->plan('pro'));

        $this->postJson(self::HOOK, $this->notif($inv))->assertJsonPath('message', 'paid');

        $cur = DB::table('company_subscriptions')->where('company_id', $c->id)->where('is_current', true)->first();
        $this->assertSame((int) $this->plan('pro')->id, (int) $cur->plan_id);
        $this->assertSame('naik', $cur->jenis);
        $this->assertSame(now()->toDateString(), $cur->mulai_pada);
        $this->assertSame(now()->addDays(30)->toDateString(), $cur->berakhir_pada);
    }

    public function test_perusahaan_ditutup_pembayaran_dicatat_tapi_langganan_tidak_berubah(): void
    {
        $c = $this->company();
        $inv = $this->tagihan($c, $this->plan('pro'));
        DB::table('companies')->where('id', $c->id)->update(['status' => 'closed']);

        $this->postJson(self::HOOK, $this->notif($inv))->assertOk()->assertJsonPath('message', 'paid');

        $after = DB::table('platform_subscription_invoices')->where('id', $inv->id)->first();
        $this->assertSame('paid', $after->status);
        $this->assertNotNull($after->catatan);
        $this->assertSame(0, DB::table('company_subscriptions')->where('company_id', $c->id)->count());
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'subscription.paid_not_applied', 'target_id' => $c->id]);
    }

    public function test_cek_status_membaca_midtrans_dan_mengaktifkan_langganan(): void
    {
        $c = $this->company();
        $inv = $this->tagihan($c, $this->plan('pro'));
        Http::fake(['api.sandbox.midtrans.com/*' => Http::response([
            'status_code' => '200', 'order_id' => $inv->order_id, 'gross_amount' => '150000.00', 'transaction_status' => 'settlement',
            'transaction_id' => 'trx-x', 'payment_type' => 'qris', 'fraud_status' => 'accept',
        ])]);

        $this->as($this->owner, $c)->post(route('web.subscription.sync', $inv->id))->assertRedirect(route('web.subscription.index'))->assertSessionHas('success');

        $this->assertSame('paid', DB::table('platform_subscription_invoices')->where('id', $inv->id)->value('status'));
        $this->assertSame(1, DB::table('company_subscriptions')->where('company_id', $c->id)->where('is_current', true)->count());
    }

    public function test_cek_status_belum_ada_transaksi_di_midtrans(): void
    {
        $c = $this->company();
        $inv = $this->tagihan($c, $this->plan('pro'));
        Http::fake(['api.sandbox.midtrans.com/*' => Http::response(['status_code' => '404', 'status_message' => "Transaction doesn't exist."])]);

        $this->as($this->owner, $c)->post(route('web.subscription.sync', $inv->id))->assertSessionHasErrors('form');
        $this->assertSame('pending', DB::table('platform_subscription_invoices')->where('id', $inv->id)->value('status'));
    }

    public function test_cek_status_tagihan_perusahaan_lain_404(): void
    {
        $a = $this->company();
        $b = $this->company();
        $inv = $this->tagihan($b, $this->plan('pro'));
        Http::fake();

        $this->as($this->owner, $a)->post(route('web.subscription.sync', $inv->id))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_menu_langganan_tampil_di_panel(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertOk()->assertSee(route('web.subscription.index'), false);
    }
}
