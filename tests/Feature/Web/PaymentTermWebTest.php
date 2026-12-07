<?php

namespace Tests\Feature\Web;

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\PaymentTerm;
use App\Models\Role;
use App\Models\User;
use App\Services\Accounting\PaymentTerms\PaymentTermService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Fase 6: fondasi Web (login sesi, perusahaan aktif dari sesi, hak per fitur) lewat SATU fitur master:
 * Syarat Pembayaran. Memerlukan MySQL asli (lihat Tests\TestCase). Belum dijalankan oleh penyusun; jalankan:
 *   php artisan test --filter=PaymentTermWebTest
 */
class PaymentTermWebTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create(['email' => 'owner@contoh.id', 'password' => 'rahasia123'])->fresh();
    }

    private function company(?User $owner = null): Company
    {
        return app(CreateCompany::class)->handle($owner ?? $this->owner, [
            'nama' => 'PT Web ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01',
        ]);
    }

    private function in(Company $c, callable $fn): mixed
    {
        return app(CurrentCompany::class)->runAs($c, $fn);
    }

    private function term(Company $c, string $nama, int $hari = 30): PaymentTerm
    {
        return $this->in($c, fn () => app(PaymentTermService::class)->create(['nama' => $nama, 'jumlah_hari' => $hari]));
    }

    private function member(Company $c, string $role): User
    {
        $u = User::factory()->create()->fresh();
        CompanyUser::create([
            'company_id' => $c->id, 'user_id' => $u->id, 'status' => 'active',
            'role_id' => Role::whereNull('company_id')->where('nama', $role)->value('id'),
        ]);

        return $u;
    }

    /** Masuk sebagai $u dengan perusahaan $c sudah dipilih di sesi. */
    private function as(User $u, Company $c): static
    {
        return $this->actingAs($u, 'web')->withSession(['active_company' => $c->public_id]);
    }

    private const BASE = '/panel/akuntansi/syarat-pembayaran';

    public function test_tamu_diarahkan_ke_halaman_login(): void
    {
        $this->get('/panel')->assertRedirect(route('web.login'));
        $this->get(self::BASE)->assertRedirect(route('web.login'));
        $this->get(route('web.login'))->assertOk()->assertSee('Masuk');
    }

    public function test_login_lalu_perusahaan_tunggal_dipilih_otomatis(): void
    {
        $c = $this->company();

        $this->post(route('web.login.store'), ['email' => 'owner@contoh.id', 'password' => 'rahasia123'])
            ->assertRedirect(route('web.dashboard'));
        $this->assertAuthenticatedAs($this->owner, 'web');
        $this->assertNotNull($this->owner->fresh()->last_login);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->owner->id, 'aksi' => 'login']);

        $this->get(route('web.dashboard'))->assertRedirect(route('web.company.choose'));
        $this->get(route('web.company.choose'))
            ->assertRedirect(route('web.dashboard'))
            ->assertSessionHas('active_company', $c->public_id);
        $this->get(route('web.dashboard'))->assertOk()->assertSee($c->nama);
    }

    public function test_sandi_salah_ditolak_dan_percobaan_dibatasi(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('web.login.store'), ['email' => 'owner@contoh.id', 'password' => 'salah'])
                ->assertSessionHasErrors('email');
        }
        $this->assertGuest('web');
        $this->post(route('web.login.store'), ['email' => 'owner@contoh.id', 'password' => 'salah'])->assertStatus(429);
    }

    public function test_dua_perusahaan_menampilkan_pilihan_dan_bukan_anggota_ditolak(): void
    {
        $a = $this->company();
        $b = $this->company();
        $asing = $this->company(User::factory()->create());

        $this->actingAs($this->owner, 'web')->get(route('web.company.choose'))
            ->assertOk()->assertSee($a->nama)->assertSee($b->nama)->assertDontSee($asing->nama);

        $this->actingAs($this->owner, 'web')->post(route('web.company.select'), ['company_id' => $asing->public_id])
            ->assertSessionHasErrors('company_id')->assertSessionMissing('active_company');

        $this->actingAs($this->owner, 'web')->post(route('web.company.select'), ['company_id' => $b->public_id])
            ->assertRedirect(route('web.dashboard'))->assertSessionHas('active_company', $b->public_id);
    }

    public function test_sesi_dengan_perusahaan_tidak_sah_dikembalikan_ke_pilihan(): void
    {
        $asing = $this->company(User::factory()->create());

        $this->as($this->owner, $asing)->get(self::BASE)->assertRedirect(route('web.company.choose'));
    }

    public function test_index_hanya_menampilkan_syarat_perusahaan_aktif(): void
    {
        $a = $this->company();
        $b = $this->company(User::factory()->create());
        $this->term($a, 'Net A');
        $this->term($b, 'Net B');

        $this->as($this->owner, $a)->get(self::BASE)->assertOk()->assertSee('Net A')->assertDontSee('Net B');
    }

    public function test_tambah_syarat_valid_dengan_diskon_dikosongkan(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(self::BASE, ['nama' => 'Net 45', 'jumlah_hari' => '45', 'diskon_persen' => '', 'diskon_hari' => ''])
            ->assertRedirect(route('web.accounting.payment-terms.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('payment_terms', ['company_id' => $c->id, 'nama' => 'Net 45', 'jumlah_hari' => 45, 'is_aktif' => 1]);
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'payment_term', 'aksi' => 'create']);
    }

    public function test_validasi_formulir_menolak_isian_tidak_sah(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(self::BASE, ['nama' => '', 'jumlah_hari' => '9999'])
            ->assertSessionHasErrors(['nama', 'jumlah_hari']);
        $this->assertDatabaseCount('payment_terms', 0);
    }

    public function test_aturan_service_tampil_sebagai_galat_formulir(): void
    {
        $c = $this->company();

        // diskon 2% tanpa hari diskon: ditolak PaymentTermService
        $this->as($this->owner, $c)->post(self::BASE, ['nama' => 'Salah', 'jumlah_hari' => '30', 'diskon_persen' => '2', 'diskon_hari' => ''])
            ->assertSessionHasErrors('form');
        $this->assertDatabaseMissing('payment_terms', ['nama' => 'Salah']);

        $this->term($c, 'Kembar');
        $this->as($this->owner, $c)->post(self::BASE, ['nama' => 'Kembar', 'jumlah_hari' => '10'])->assertSessionHasErrors('form');
    }

    public function test_ubah_dan_nonaktifkan_syarat(): void
    {
        $c = $this->company();
        $t = $this->term($c, 'Net 30');

        $this->as($this->owner, $c)->get(self::BASE . "/{$t->id}/ubah")->assertOk()->assertSee('Net 30');

        $this->as($this->owner, $c)->put(self::BASE . "/{$t->id}", ['nama' => 'Net 60', 'jumlah_hari' => '60', 'diskon_persen' => '2', 'diskon_hari' => '10', 'is_aktif' => '0'])
            ->assertRedirect(route('web.accounting.payment-terms.index'));

        $row = PaymentTerm::withoutGlobalScopes()->find($t->id);
        $this->assertSame('Net 60', $row->nama);
        $this->assertSame(60, $row->jumlah_hari);
        $this->assertSame(10, $row->diskon_hari);
        $this->assertFalse($row->is_aktif);
    }

    public function test_hapus_syarat(): void
    {
        $c = $this->company();
        $t = $this->term($c, 'Hapus Aku');

        $this->as($this->owner, $c)->delete(self::BASE . "/{$t->id}")
            ->assertRedirect(route('web.accounting.payment-terms.index'))->assertSessionHas('success');
        $this->assertDatabaseMissing('payment_terms', ['id' => $t->id]);
    }

    public function test_isolasi_lintas_perusahaan_untuk_ubah_dan_hapus(): void
    {
        $a = $this->company();
        $b = $this->company(User::factory()->create());
        $tb = $this->term($b, 'Milik B');

        $this->as($this->owner, $a)->get(self::BASE . "/{$tb->id}/ubah")->assertNotFound();
        $this->as($this->owner, $a)->put(self::BASE . "/{$tb->id}", ['nama' => 'Curian', 'jumlah_hari' => '1'])->assertNotFound();
        $this->as($this->owner, $a)->delete(self::BASE . "/{$tb->id}")->assertNotFound();
        $this->assertDatabaseHas('payment_terms', ['id' => $tb->id, 'nama' => 'Milik B']);
    }

    public function test_hak_akses_per_role(): void
    {
        $c = $this->company();
        $t = $this->term($c, 'Net 30');
        $gudang = $this->member($c, 'Purchasing');   // perusahaan = V (lihat saja); Gudang memang tanpa Syarat Pembayaran

        $this->as($gudang, $c)->get(self::BASE)->assertOk()->assertDontSee('+ Tambah');
        $this->as($gudang, $c)->get(self::BASE . '/baru')->assertForbidden();
        $this->as($gudang, $c)->post(self::BASE, ['nama' => 'X', 'jumlah_hari' => '1'])->assertForbidden();
        $this->as($gudang, $c)->put(self::BASE . "/{$t->id}", ['nama' => 'X', 'jumlah_hari' => '1'])->assertForbidden();
        $this->as($gudang, $c)->delete(self::BASE . "/{$t->id}")->assertForbidden();

        $this->as($this->owner, $c)->get(self::BASE)->assertOk()->assertSee('+ Tambah');
    }

    public function test_keluar_mengakhiri_sesi(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.logout'))->assertRedirect(route('web.login'));
        $this->assertGuest('web');
        $this->assertDatabaseHas('audit_logs', ['user_id' => $this->owner->id, 'aksi' => 'logout']);
    }

    public function test_spa_dan_api_tidak_terpengaruh(): void
    {
        $this->get('/')->assertOk()->assertViewIs('landing');
        $this->get('/app')->assertRedirect('/panel');
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }
}
