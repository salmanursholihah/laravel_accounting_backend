<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\CompanyUser;
use App\Models\User;
use App\Services\SuperAdmin\RoleOverviewService;
use Tests\Feature\Web\Concerns\PanelTestHelpers;

/** SA-6a: Peran & hak akses, dashboard diperkaya, sidebar berkelompok. Jalankan: php artisan test --filter=SuperAdminRoleTest */
class SuperAdminRoleTest extends SuperAdminTestCase
{
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->fresh();
    }

    public function test_menu_peran_ditolak_untuk_tamu_dan_pengguna_tenant(): void
    {
        foreach (['/platform/peran', '/platform/peran/Owner'] as $url) {
            $this->get($url)->assertRedirect(route('sa.login'));
        }
        foreach (['/platform/peran', '/platform/peran/Owner'] as $url) {
            $this->actingAs($this->owner, 'web')->get($url)->assertForbidden();
        }
    }

    public function test_halaman_peran_tanpa_nama_email_atau_uang(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $kasir = $this->anggota($c, 'Kasir');
        $res = $this->asAdmin($a)->get(route('sa.roles.index'))->assertOk();
        foreach (['Owner', 'Admin', 'Akuntan', 'Kasir', 'Gudang', 'Purchasing'] as $r) {
            $res->assertSee($r);
        }
        $res->assertDontSee($kasir->email)->assertDontSee('owner@contoh.test')->assertDontSee('Rp ');
        $this->asAdmin($a)->get(route('sa.roles.show', 'Kasir'))->assertOk()->assertSee('Lihat')->assertDontSee($kasir->email);
    }

    public function test_jumlah_pengguna_per_role_benar(): void
    {
        $c = $this->company();
        $this->anggota($c, 'Kasir');
        $this->anggota($c, 'Kasir');
        $mati = $this->anggota($c, 'Gudang');
        CompanyUser::query()->where('company_id', $c->id)->where('user_id', $mati->id)->update(['status' => 'inactive']);
        $n = app(RoleOverviewService::class)->usersPerRole();
        $this->assertSame(2, $n['Kasir']);
        $this->assertSame(1, $n['Owner']);
        $this->assertSame(0, $n['Gudang']);
        $this->assertSame(0, $n['kustom']);
    }

    public function test_detail_role_dan_role_tidak_dikenal(): void
    {
        [$a] = $this->duaAdmin();
        $this->asAdmin($a)->get(route('sa.roles.show', 'Owner'))->assertOk()->assertSee('Penuh');
        $this->asAdmin($a)->get('/platform/peran/Tidak-Ada')->assertNotFound();
    }

    public function test_dashboard_menampilkan_komposisi_dan_perusahaan_tanpa_owner(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->asAdmin($a)->get(route('sa.dashboard'))->assertOk()->assertSee('Pengguna per role')->assertSee('Perusahaan aktif per paket')->assertSee('Pengguna ber-2FA');
        $this->assertSame(0, app(RoleOverviewService::class)->composition()['tanpa_owner']);
        CompanyUser::query()->where('company_id', $c->id)->update(['status' => 'inactive']);
        $k = app(RoleOverviewService::class)->composition();
        $this->assertSame(1, $k['tanpa_owner']);
        $this->asAdmin($a)->get(route('sa.dashboard'))->assertSee($c->nama);
    }

    public function test_persentase_2fa(): void
    {
        $this->company();
        $k = app(RoleOverviewService::class)->composition();
        $this->assertSame(0, $k['dua_fa']['persen']);
        $this->owner->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->assertSame(100, app(RoleOverviewService::class)->composition()['dua_fa']['persen']);
    }

    public function test_detail_perusahaan_memuat_anggota_per_role(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->anggota($c, 'Kasir');
        $this->asAdmin($a)->get(route('sa.companies.show', $c->public_id))->assertOk()->assertSee('Anggota per role')->assertSee('Kasir');
    }

    public function test_sidebar_berkelompok_dan_tanpa_segera(): void
    {
        [$a] = $this->duaAdmin();
        $res = $this->asAdmin($a)->get(route('sa.dashboard'))->assertOk();
        foreach (['Inti', 'Paket & fitur', 'Sistem', 'Tampilan', 'Peran & hak akses'] as $t) {
            $res->assertSee($t);
        }
        $res->assertDontSee('Segera');
    }
}
