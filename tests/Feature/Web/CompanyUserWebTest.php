<?php

namespace Tests\Feature\Web;

use App\Models\CompanyUser;
use App\Models\User;
use App\Services\Platform\Access\CompanyUserService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * Panel Web Pengguna (/panel/pengaturan/pengguna). Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=CompanyUserWebTest
 * Penerimaan undangan (accept) tetap lewat API dan tidak dites di sini.
 */
class CompanyUserWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function membershipId($c, User $u): int
    {
        return (int) CompanyUser::query()->where('company_id', $c->id)->where('user_id', $u->id)->value('id');
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/pengaturan/pengguna')->assertRedirect(route('web.login'));
    }

    public function test_daftar_menampilkan_anggota_dan_penanda_anda(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->get(route('web.settings.users.index'))->assertOk()->assertSee($this->owner->email)->assertSee('Anda');
    }

    public function test_undang_pengguna_membuat_undangan_dan_menampilkan_token_sekali(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.settings.users.invite'), ['email' => 'Baru@Uji.Test', 'role_id' => $this->roleId('Kasir')])
            ->assertRedirect(route('web.settings.users.index'))->assertSessionHas('invite')->assertSessionHas('success');

        $this->assertDatabaseHas('user_invitations', ['company_id' => $c->id, 'email' => 'baru@uji.test', 'role_id' => $this->roleId('Kasir'), 'status' => 'pending']);
        $this->as($this->owner, $c)->get(route('web.settings.users.index'))->assertSee('baru@uji.test')->assertSee('Undangan tertunda');
    }

    public function test_undang_email_yang_sudah_anggota_ditolak(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.settings.users.invite'), ['email' => $this->owner->email, 'role_id' => $this->roleId('Kasir')])
            ->assertSessionHasErrors('form');
    }

    public function test_validasi_email_dan_role_wajib(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.settings.users.invite'), ['email' => 'bukan-email'])->assertSessionHasErrors(['email', 'role_id']);
    }

    public function test_batalkan_undangan(): void
    {
        $c = $this->company();
        $inv = $this->in($c, fn () => app(CompanyUserService::class)->invite('batal@uji.test', $this->roleId('Kasir'), $this->owner));

        $this->as($this->owner, $c)->delete(route('web.settings.users.invitations.destroy', $inv['id']))->assertSessionHas('success');
        $this->assertDatabaseHas('user_invitations', ['id' => $inv['id'], 'status' => 'revoked']);
    }

    public function test_ubah_role_dan_nonaktifkan_anggota_lain(): void
    {
        $c = $this->company();
        $kasir = $this->anggota($c, 'Kasir');
        $mid = $this->membershipId($c, $kasir);

        $this->as($this->owner, $c)->put(route('web.settings.users.role', $mid), ['role_id' => $this->roleId('Gudang')])->assertSessionHas('success');
        $this->assertDatabaseHas('company_users', ['id' => $mid, 'role_id' => $this->roleId('Gudang')]);

        $this->as($this->owner, $c)->put(route('web.settings.users.status', $mid), ['status' => 'inactive'])->assertSessionHas('success');
        $this->assertDatabaseHas('company_users', ['id' => $mid, 'status' => 'inactive']);
    }

    public function test_tidak_bisa_mengubah_akun_sendiri(): void
    {
        $c = $this->company();
        $mine = $this->membershipId($c, $this->owner);

        $this->as($this->owner, $c)->put(route('web.settings.users.status', $mine), ['status' => 'inactive'])->assertSessionHas('error');
        $this->assertDatabaseHas('company_users', ['id' => $mine, 'status' => 'active']);
    }

    public function test_status_tidak_valid_ditolak(): void
    {
        $c = $this->company();
        $mid = $this->membershipId($c, $this->anggota($c, 'Kasir'));

        $this->as($this->owner, $c)->put(route('web.settings.users.status', $mid), ['status' => 'ngawur'])->assertSessionHasErrors('status');
    }

    public function test_anggota_perusahaan_lain_tidak_terlihat_dan_ubah_404(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $midB = $this->membershipId($b, $other);

        $this->as($this->owner, $a)->get(route('web.settings.users.index'))->assertDontSee($other->email);
        $this->as($this->owner, $a)->put(route('web.settings.users.status', $midB), ['status' => 'inactive'])->assertNotFound();
        $this->assertDatabaseHas('company_users', ['id' => $midB, 'status' => 'active']);
    }

    public function test_peran_tanpa_hak_ditolak_403(): void
    {
        $c = $this->company();
        $gudang = $this->anggota($c, 'Gudang');

        $this->as($gudang, $c)->get(route('web.settings.users.index'))->assertForbidden();
        $this->as($gudang, $c)->post(route('web.settings.users.invite'), ['email' => 'x@uji.test', 'role_id' => $this->roleId('Kasir')])->assertForbidden();
    }
}
