<?php

namespace Tests\Feature\Web;

use App\Models\User;
use App\Services\Platform\Landing\LandingContent;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Pendaftaran mandiri (/panel/daftar) dan landing dinamis. Memerlukan MySQL asli. Jalankan: php artisan test --filter=RegisterWebTest */
class RegisterWebTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
    }

    private function superAdmin(): User
    {
        $u = User::factory()->create();
        $u->forceFill(['is_admin_platform' => true])->save();

        return $u->fresh();
    }

    private function tutupPendaftaran(): void
    {
        DB::table('platform_landing')->insert(['kunci' => 'umum', 'aktif' => true, 'urutan' => 0, 'isi' => json_encode(['buka_pendaftaran' => false]), 'updated_at' => now()]);
    }

    private function data(array $o = []): array
    {
        return $o + [
            'name' => 'Budi Santoso', 'email' => 'budi@example.com',
            'password' => 'Rahasia123', 'password_confirmation' => 'Rahasia123',
            'nama_perusahaan' => 'Toko Budi', 'template' => 'dagang',
            'tanggal_mulai_pembukuan' => '2026-01-01', 'setuju' => '1',
        ];
    }

    public function test_tamu_bisa_membuka_form_daftar(): void
    {
        $this->get(route('web.register'))->assertOk()->assertSee('Buat akun')->assertSee('Nama perusahaan');
    }

    public function test_super_admin_tidak_dialihkan_dan_sesinya_tetap(): void
    {
        $sa = $this->superAdmin();

        $this->actingAs($sa, 'web')->get(route('web.register'))->assertOk()->assertSee('Buat akun');
        $this->assertAuthenticatedAs($sa, 'web');
    }

    public function test_pengguna_perusahaan_yang_sudah_login_diarahkan_ke_dashboard(): void
    {
        $u = User::factory()->create()->fresh();

        $this->actingAs($u, 'web')->get(route('web.register'))->assertRedirect(route('web.dashboard'));
        $this->actingAs($u, 'web')->post(route('web.register.store'), $this->data())->assertRedirect(route('web.dashboard'));
        $this->assertDatabaseMissing('users', ['email' => 'budi@example.com']);
    }

    public function test_daftar_membuat_akun_perusahaan_owner_dan_login(): void
    {
        $r = $this->post(route('web.register.store'), $this->data());

        $r->assertRedirect(route('web.dashboard'));
        $this->assertAuthenticated('web');
        $user = User::where('email', 'budi@example.com')->firstOrFail();
        $company = DB::table('companies')->where('nama', 'Toko Budi')->first();
        $this->assertNotNull($company);
        $this->assertSame($user->getKey(), (int) auth('web')->id());
        $this->assertDatabaseHas('company_users', ['company_id' => $company->id, 'user_id' => $user->getKey(), 'status' => 'active']);
        $owner = DB::table('company_users as cu')->join('roles as r', 'r.id', '=', 'cu.role_id')->where('cu.user_id', $user->getKey())->value('r.nama');
        $this->assertSame('Owner', $owner);
        $r->assertSessionHas('active_company', $company->public_id);
        $this->assertFalse((bool) $user->is_admin_platform);
    }

    public function test_email_yang_sudah_terdaftar_ditolak(): void
    {
        User::factory()->create(['email' => 'budi@example.com']);

        $this->post(route('web.register.store'), $this->data())->assertSessionHasErrors('email');
        $this->assertGuest('web');
        $this->assertDatabaseMissing('companies', ['nama' => 'Toko Budi']);
    }

    public function test_kata_sandi_lemah_dan_tanpa_persetujuan_ditolak(): void
    {
        $this->post(route('web.register.store'), $this->data(['password' => 'abc', 'password_confirmation' => 'abc']))->assertSessionHasErrors('password');
        $this->post(route('web.register.store'), $this->data(['setuju' => null]))->assertSessionHasErrors('setuju');
        $this->assertDatabaseMissing('users', ['email' => 'budi@example.com']);
    }

    public function test_kolom_jebakan_bot_membatalkan_pendaftaran(): void
    {
        $this->post(route('web.register.store'), $this->data(['website' => 'http://spam.example']))->assertSessionHasErrors('website');
        $this->assertDatabaseMissing('users', ['email' => 'budi@example.com']);
    }

    public function test_pendaftaran_ditutup_menolak_post_dan_menyembunyikan_tombol(): void
    {
        $this->tutupPendaftaran();

        $this->get(route('web.register'))->assertOk()->assertSee('Pendaftaran ditutup');
        $this->post(route('web.register.store'), $this->data())->assertRedirect(route('web.register'));
        $this->assertDatabaseMissing('users', ['email' => 'budi@example.com']);
        $this->get('/')->assertOk()->assertDontSee('/panel/daftar');
    }

    public function test_landing_terbuka_menampilkan_tombol_daftar(): void
    {
        $this->get('/')->assertOk()->assertViewIs('landing')->assertSee(route('web.register'), false);
    }

    public function test_konten_landing_yang_disimpan_super_admin_tampil_dan_tautan_jahat_jadi_aman(): void
    {
        $sa = $this->superAdmin();
        $isi = LandingContent::normalize('hero', ['judul' => 'Judul *Khusus* Uji', 'cta1_teks' => 'Klik', 'cta1_link' => 'javascript:alert(1)'], []);
        LandingContent::save($sa, 'hero', $isi, true, 'uji');

        $this->get('/')->assertOk()->assertSee('Judul', false)->assertSee('<em>Khusus</em>', false)->assertDontSee('javascript:alert', false);
    }

    public function test_bagian_nonaktif_tidak_tampil(): void
    {
        $sa = $this->superAdmin();
        $this->get('/')->assertSee('Pertanyaan umum');

        LandingContent::setActive($sa, 'faq', false);

        $this->get('/')->assertDontSee('Pertanyaan umum');
    }

    public function test_super_admin_bisa_melihat_pratinjau_landing_tanpa_dialihkan(): void
    {
        $sa = $this->superAdmin();

        $this->actingAs($sa, 'web')->get('/?pratinjau=1')->assertOk()->assertViewIs('landing')->assertSee('Pratinjau Super Admin');
        $this->actingAs($sa, 'web')->get('/')->assertRedirect(route('sa.dashboard'));
    }
}
