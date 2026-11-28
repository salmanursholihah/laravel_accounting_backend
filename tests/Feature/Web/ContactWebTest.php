<?php

namespace Tests\Feature\Web;

use App\Models\Company;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts\AccountService;
use App\Services\Hr\Contacts\ContactService;
use App\Services\Hr\Employees\EmployeeService;
use App\Services\Hr\Payroll\SalaryComponentService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Panel Web Kontak (/panel/perusahaan/kontak). Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=ContactWebTest
 */
class ContactWebTest extends TestCase
{

    use RefreshDatabase;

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
            'nama' => 'PT HR ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01',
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

    private function contact(Company $c, string $kode, string $nama = 'Kontak Uji', ?User $by = null): array
    {
        return $this->in($c, fn () => app(ContactService::class)->create(['kode' => $kode, 'nama' => $nama], $by ?? $this->owner));
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/perusahaan/kontak')->assertRedirect(route('web.login'));
    }

    public function test_tambah_kontak_lalu_tampil_di_daftar(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.hr.contacts.store'), ['kode' => 'K-001', 'nama' => 'Budi Santoso', 'email' => 'budi@example.test', 'kota' => 'Yogyakarta'])
            ->assertRedirect(route('web.hr.contacts.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('contacts', ['company_id' => $c->id, 'kode' => 'K-001', 'nama' => 'Budi Santoso', 'is_aktif' => 1]);
        $this->as($this->owner, $c)->get(route('web.hr.contacts.index'))->assertOk()->assertSee('Budi Santoso');
    }

    public function test_validasi_wajib_isi_dan_format_email(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.hr.contacts.store'), ['email' => 'bukan-email'])->assertSessionHasErrors(['kode', 'nama', 'email']);
    }

    public function test_kode_ganda_ditolak_dengan_pesan_service(): void
    {
        $c = $this->company();
        $this->contact($c, 'K-DUP');

        $this->as($this->owner, $c)->post(route('web.hr.contacts.store'), ['kode' => 'K-DUP', 'nama' => 'Lain'])->assertSessionHasErrors('form');
        $this->assertSame(1, DB::table('contacts')->where('company_id', $c->id)->where('kode', 'K-DUP')->count());
    }

    public function test_ubah_dan_nonaktifkan(): void
    {
        $c = $this->company();
        $k = $this->contact($c, 'K-UBH');

        $this->as($this->owner, $c)->put(route('web.hr.contacts.update', $k['id']), ['kode' => 'K-UBH', 'nama' => 'Nama Baru', 'is_aktif' => 0])
            ->assertRedirect(route('web.hr.contacts.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('contacts', ['id' => $k['id'], 'nama' => 'Nama Baru', 'is_aktif' => 0]);
    }

    public function test_kontak_tidak_bisa_dihapus(): void
    {
        $c = $this->company();
        $k = $this->contact($c, 'K-DEL');

        $this->as($this->owner, $c)->delete('/panel/perusahaan/kontak/' . $k['id'])->assertStatus(405);
        $this->assertDatabaseHas('contacts', ['id' => $k['id']]);
    }

    public function test_kontak_perusahaan_lain_tidak_terlihat_dan_edit_404(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $kb = $this->contact($b, 'RHS-B', 'Rahasia B', $other);

        $this->as($this->owner, $a)->get(route('web.hr.contacts.index'))->assertDontSee('Rahasia B');
        $this->as($this->owner, $a)->get(route('web.hr.contacts.edit', $kb['id']))->assertNotFound();
        $this->as($this->owner, $a)->put(route('web.hr.contacts.update', $kb['id']), ['kode' => 'X', 'nama' => 'Curian'])->assertNotFound();
        $this->assertDatabaseHas('contacts', ['id' => $kb['id'], 'nama' => 'Rahasia B']);
    }

    public function test_menu_menampilkan_kontak(): void
    {
        $c = $this->company();
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertSee('Kontak');
    }
}
