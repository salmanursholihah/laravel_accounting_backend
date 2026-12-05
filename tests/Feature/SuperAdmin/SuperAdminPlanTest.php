<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Services\Platform\Plans\PlanResolver;
use App\Services\SuperAdmin\SubscriptionAdminService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Feature\Web\Concerns\PanelTestHelpers;

/** SA-2 Menu 4: paket dan langganan manual. Jalankan: php artisan test --filter=SuperAdminPlanTest */
class SuperAdminPlanTest extends SuperAdminTestCase
{
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->fresh();
    }

    private function planId(string $kode): int
    {
        return (int) DB::table('platform_plans')->where('kode', $kode)->value('id');
    }

    public function test_menu_sa2_ditolak_untuk_tamu_dan_pengguna_tenant(): void
    {
        $c = $this->company();
        foreach (['/platform/paket', '/platform/feature-flag', '/platform/template', '/platform/template/coa'] as $url) {
            $this->get($url)->assertRedirect(route('sa.login'));
        }
        foreach (['/platform/paket', '/platform/feature-flag', '/platform/template', '/platform/template/coa'] as $url) {
            $this->actingAs($this->owner, 'web')->get($url)->assertForbidden();
        }
        $this->actingAs($this->owner, 'web')->post(route('sa.companies.subscription', $c->public_id), ['plan_id' => $this->planId('pro'), 'mode' => 'active', 'alasan' => 'coba saja'])->assertForbidden();
        $this->actingAs($this->owner, 'web')->post(route('sa.plans.store'), ['kode' => 'x', 'nama' => 'X', 'alasan' => 'coba saja'])->assertForbidden();
        $this->actingAs($this->owner, 'web')->put(route('sa.templates.update', 'coa'), ['data' => '{}', 'alasan' => 'coba saja'])->assertForbidden();
        $this->assertDatabaseMissing('platform_plans', ['kode' => 'x']);
    }

    public function test_rute_platform_tidak_membuka_data_keuangan_tenant(): void
    {
        foreach (Route::getRoutes() as $r) {
            if (str_starts_with($r->uri(), 'platform')) {
                $this->assertDoesNotMatchRegularExpression('/jurnal|faktur|laporan|masuk-sebagai|impersonate|tenant/i', $r->uri(), 'Rute platform tidak boleh menjangkau data keuangan: ' . $r->uri());
            }
        }
    }

    public function test_paket_dibuat_dengan_alasan_dan_tercatat(): void
    {
        [$a] = $this->duaAdmin();
        $body = ['kode' => 'biz', 'nama' => 'Business', 'max_users' => 50, 'max_tx_month' => 20000, 'features' => ['analisa_ai'], 'urutan' => 3];

        $this->asAdmin($a)->post(route('sa.plans.store'), $body)->assertSessionHasErrors('alasan');
        $this->assertDatabaseMissing('platform_plans', ['kode' => 'biz']);

        $this->asAdmin($a)->post(route('sa.plans.store'), $body + ['alasan' => 'Paket baru untuk usaha menengah'])->assertSessionHas('success');
        $p = DB::table('platform_plans')->where('kode', 'biz')->first();
        $this->assertSame(50, (int) $p->max_users);
        $this->assertNull($p->max_companies); // kosong = tanpa batas
        $this->assertSame(['analisa_ai'], json_decode($p->features_json, true));
        $this->assertDatabaseHas('platform_audit_logs', ['actor_id' => $a->id, 'aksi' => 'plan.create', 'target_type' => 'plan', 'alasan' => 'Paket baru untuk usaha menengah']);

        $this->asAdmin($a)->post(route('sa.plans.store'), $body + ['alasan' => 'Kode dobel'])->assertSessionHasErrors('form');
        $this->asAdmin($a)->post(route('sa.plans.store'), ['kode' => 'zz', 'nama' => 'Z', 'features' => ['tidak_ada'], 'alasan' => 'Flag palsu'])->assertSessionHasErrors('form');
        $this->assertDatabaseMissing('platform_plans', ['kode' => 'zz']);
    }

    public function test_paket_diubah_dan_paket_bawaan_tidak_bisa_dinonaktifkan(): void
    {
        [$a] = $this->duaAdmin();
        $pro = $this->planId('pro');
        $this->asAdmin($a)->put(route('sa.plans.update', $pro), ['nama' => 'Pro', 'max_users' => 20, 'max_tx_month' => 9000, 'alasan' => 'Naik kuota'])->assertSessionHas('success');
        $this->assertSame(20, (int) DB::table('platform_plans')->where('id', $pro)->value('max_users'));
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'plan.update', 'target_label' => 'pro']);

        $free = $this->planId('free');
        $this->asAdmin($a)->post(route('sa.plans.toggle', $free), ['aktif' => 0, 'alasan' => 'Coba matikan'])->assertSessionHasErrors('form');
        $this->assertTrue((bool) DB::table('platform_plans')->where('id', $free)->value('is_active'));

        $this->asAdmin($a)->post(route('sa.plans.default', $pro), ['alasan' => 'Pro jadi bawaan'])->assertSessionHas('success');
        $this->assertSame(1, DB::table('platform_plans')->where('is_default', true)->count());
        $this->asAdmin($a)->post(route('sa.plans.toggle', $free), ['aktif' => 0, 'alasan' => 'Free tidak dipakai'])->assertSessionHas('success');
    }

    public function test_tetapkan_ubah_dan_riwayat_langganan(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $url = route('sa.companies.subscription', $c->public_id);

        $this->asAdmin($a)->post($url, ['plan_id' => $this->planId('pro'), 'mode' => 'active'])->assertSessionHasErrors('alasan');
        $this->assertSame(0, DB::table('company_subscriptions')->where('company_id', $c->id)->count());

        $this->asAdmin($a)->post($url, ['plan_id' => $this->planId('pro'), 'mode' => 'active', 'alasan' => 'Bayar bulan ini'])->assertSessionHas('success');
        $this->asAdmin($a)->post($url, ['plan_id' => $this->planId('free'), 'mode' => 'active', 'alasan' => 'Tidak perpanjang'])->assertSessionHas('success');

        $rows = DB::table('company_subscriptions')->where('company_id', $c->id)->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(['tetapkan', 'turun'], $rows->pluck('jenis')->all());
        $this->assertSame(1, $rows->where('is_current', 1)->count());
        $this->assertSame('free', app(PlanResolver::class)->for($c->id)['plan']->kode);
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'subscription.assign', 'target_id' => $c->id, 'alasan' => 'Tidak perpanjang']);
        $this->asAdmin($a)->get(route('sa.companies.show', $c->public_id))->assertOk()->assertSee('Riwayat langganan');
    }

    public function test_trial_memakai_hari_trial_paket_dan_paket_tanpa_trial_ditolak(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $url = route('sa.companies.subscription', $c->public_id);

        $this->asAdmin($a)->post($url, ['plan_id' => $this->planId('free'), 'mode' => 'trial', 'alasan' => 'Coba trial'])->assertSessionHasErrors('form');
        $this->asAdmin($a)->post($url, ['plan_id' => $this->planId('pro'), 'mode' => 'trial', 'mulai' => '2026-12-01', 'alasan' => 'Trial 14 hari'])->assertSessionHas('success');
        $sub = DB::table('company_subscriptions')->where('company_id', $c->id)->where('is_current', 1)->first();
        $this->assertSame('trial', $sub->status);
        $this->assertSame('2026-12-15', $sub->berakhir_pada);
    }

    public function test_perpanjang_hanya_ke_tanggal_lebih_jauh(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->asAdmin($a)->post(route('sa.companies.extend', $c->public_id), ['berakhir' => '2027-01-31', 'alasan' => 'Belum ada langganan'])->assertSessionHasErrors('form');

        $this->asAdmin($a)->post(route('sa.companies.subscription', $c->public_id), ['plan_id' => $this->planId('pro'), 'mode' => 'active', 'mulai' => '2026-12-01', 'berakhir' => '2026-12-31', 'alasan' => 'Awal langganan'])->assertSessionHas('success');
        $this->asAdmin($a)->post(route('sa.companies.extend', $c->public_id), ['berakhir' => '2026-12-20', 'alasan' => 'Mundur'])->assertSessionHasErrors('form');
        $this->asAdmin($a)->post(route('sa.companies.extend', $c->public_id), ['berakhir' => '2027-01-31', 'alasan' => 'Bayar lagi'])->assertSessionHas('success');

        $this->assertSame('2027-01-31', DB::table('company_subscriptions')->where('company_id', $c->id)->where('is_current', 1)->value('berakhir_pada'));
        $this->assertSame(2, DB::table('company_subscriptions')->where('company_id', $c->id)->count());
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'subscription.extend', 'target_id' => $c->id]);
    }

    public function test_tanpa_langganan_legacy_kedaluwarsa_jatuh_ke_paket_bawaan(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $r = app(PlanResolver::class);
        $this->assertSame('legacy', $r->for($c->id)['mode']);
        $this->assertNull($r->limit($c->id, 'max_users'));

        app(SubscriptionAdminService::class)->assign($a, $c, $this->planId('pro'), 'active', now()->subDays(40)->toDateString(), now()->subDay()->toDateString(), 'Sudah lewat');
        $x = $r->for($c->id);
        $this->assertSame('fallback', $x['mode']);
        $this->assertSame('free', $x['plan']->kode);
        $this->assertSame(3, $r->limit($c->id, 'max_users'));
    }

    public function test_log_platform_sa2_tidak_bisa_diubah(): void
    {
        [$a] = $this->duaAdmin();
        $this->asAdmin($a)->post(route('sa.plans.store'), ['kode' => 'biz', 'nama' => 'Business', 'alasan' => 'Catatan awal'])->assertSessionHas('success');
        $log = PlatformAuditLog::query()->where('aksi', 'plan.create')->firstOrFail();
        $this->expectException(\LogicException::class);
        $log->update(['alasan' => 'diubah']);
    }
}
