<?php

namespace Tests\Feature\SuperAdmin;

use Tests\Feature\Web\Concerns\PanelTestHelpers;
use App\Models\User;
use App\Services\Platform\Actions\CreateCompany;
use Illuminate\Support\Facades\Route;

class SuperAdminAccessTest extends SuperAdminTestCase
{
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->fresh();
    }

    public function test_tamu_diarahkan_ke_login_platform(): void
    {
        $this->get('/platform')->assertRedirect(route('sa.login'));
        $this->get('/platform/perusahaan')->assertRedirect(route('sa.login'));
        $this->get('/platform/audit')->assertRedirect(route('sa.login'));
    }

    public function test_pengguna_tenant_biasa_ditolak(): void
    {
        $this->actingAs($this->owner, 'web')->get('/platform')->assertForbidden();
        $this->actingAs($this->owner, 'web')->get('/platform/perusahaan')->assertForbidden();
        $this->actingAs($this->owner, 'web')->post('/platform/super-admin/jadikan', ['email' => 'x@y.z', 'alasan' => 'coba saja'])->assertForbidden();
    }

    public function test_super_admin_tanpa_2fa_dipaksa_mengaktifkan_2fa(): void
    {
        $a = $this->makeAdmin('sa1@platform.test', twoFactor: false);
        $this->actingAs($a, 'web')->get('/platform')->assertRedirect(route('sa.2fa.setup'));
        $this->actingAs($a, 'web')->get('/platform/perusahaan')->assertRedirect(route('sa.2fa.setup'));
        $this->actingAs($a, 'web')->get(route('sa.2fa.setup'))->assertOk();
    }

    public function test_sesi_tanpa_verifikasi_2fa_tidak_boleh_masuk_menu(): void
    {
        $a = $this->makeAdmin();
        $this->actingAs($a, 'web')->get('/platform')->assertRedirect(route('sa.login'));
    }

    public function test_aktivasi_2fa_membuat_sesi_terverifikasi(): void
    {
        $a = $this->makeAdmin('sa1@platform.test', twoFactor: false);
        $this->actingAs($a, 'web')->post(route('sa.2fa.start'))->assertRedirect(route('sa.2fa.setup'));
        $this->actingAs($a->fresh(), 'web')->post(route('sa.2fa.confirm'), ['code' => $this->kode($a->fresh())])->assertRedirect(route('sa.2fa.setup'));
        $this->assertTrue($a->fresh()->hasTwoFactorEnabled());
        $this->actingAs($a->fresh(), 'web')->withSession(['sa_2fa_ok' => true])->get('/platform')->assertOk();
    }

    public function test_alur_login_kata_sandi_lalu_kode_2fa(): void
    {
        $a = $this->makeAdmin();
        $this->post(route('sa.login.store'), ['email' => $a->email, 'password' => 'Rahasia12345'])->assertRedirect(route('sa.2fa.challenge'));
        $this->assertGuest('web');

        $this->post(route('sa.2fa.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post(route('sa.2fa.verify'), ['code' => $this->kode($a)])->assertRedirect(route('sa.dashboard'));
        $this->assertAuthenticatedAs($a, 'web');
        $this->get('/platform')->assertOk()->assertSee('Dashboard');
        $this->assertDatabaseHas('login_histories', ['user_id' => $a->id, 'area' => 'platform', 'success' => 1]);
        $this->assertDatabaseHas('platform_audit_logs', ['actor_id' => $a->id, 'aksi' => 'admin.login']);
    }

    public function test_login_platform_menolak_akun_biasa_dan_sandi_salah(): void
    {
        $this->post(route('sa.login.store'), ['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->assertSessionHasErrors('email');
        $a = $this->makeAdmin();
        $this->post(route('sa.login.store'), ['email' => $a->email, 'password' => 'salah-salah'])->assertSessionHasErrors('email');
        $this->assertGuest('web');
        $this->assertDatabaseHas('login_histories', ['email' => $a->email, 'success' => 0, 'area' => 'platform']);
    }

    public function test_super_admin_tidak_bisa_masuk_lewat_login_panel_maupun_api(): void
    {
        $a = $this->makeAdmin('sa1@platform.test', twoFactor: false);
        $this->post(route('web.login.store'), ['email' => $a->email, 'password' => 'Rahasia12345'])->assertSessionHasErrors('email');
        $this->assertGuest('web');
        $this->withHeaders(['Origin' => 'http://localhost', 'Referer' => 'http://localhost'])
            ->postJson('/api/v1/auth/login', ['email' => $a->email, 'password' => 'Rahasia12345'])->assertStatus(422);
    }

    public function test_sesi_super_admin_tidak_bisa_memakai_panel_tenant(): void
    {
        [$a] = $this->duaAdmin();
        $this->asAdmin($a)->get('/panel')->assertRedirect(route('web.login'));
    }

    public function test_super_admin_tidak_bisa_membuat_perusahaan_atau_jadi_anggota(): void
    {
        [$a] = $this->duaAdmin();
        $this->expectException(\DomainException::class);
        app(CreateCompany::class)->handle($a, ['nama' => 'PT Terlarang', 'tanggal_mulai_pembukuan' => '2026-01-01']);
    }

    public function test_tidak_ada_rute_platform_ke_data_keuangan_atau_masuk_sebagai_tenant(): void
    {
        $uris = collect(Route::getRoutes()->getRoutes())->map(fn ($r) => $r->uri())->filter(fn ($u) => str_starts_with($u, 'platform'));
        $this->assertNotEmpty($uris);
        foreach ($uris as $u) {
            $this->assertDoesNotMatchRegularExpression('/jurnal|journal|faktur|invoice|laporan|report|ledger|buku-besar|impersonat|masuk-sebagai|login-as|stok|stock/i', $u, "Rute terlarang: {$u}");
        }
        [$a] = $this->duaAdmin();
        foreach (['/platform/jurnal', '/platform/faktur', '/platform/laporan', '/platform/masuk-sebagai/1'] as $path) {
            $this->asAdmin($a)->get($path)->assertNotFound();
        }
    }

    public function test_dashboard_hanya_agregat_dan_placeholder_untuk_data_belum_ada(): void
    {
        [$a] = $this->duaAdmin();
        $this->company();
        $this->asAdmin($a)->get('/platform')->assertOk()
            ->assertSee('Perusahaan aktif')->assertSee('Mendekati batas kuota'); // SA-2: kuota sudah berdata
    }

    public function test_sesi_dicabut_membuat_super_admin_keluar(): void
    {
        [$a] = $this->duaAdmin();
        $a->forceFill(['session_revoked_at' => now()->addSecond()])->save();
        $this->asAdmin($a->fresh())->get('/platform')->assertRedirect(route('sa.login'));
    }
}
