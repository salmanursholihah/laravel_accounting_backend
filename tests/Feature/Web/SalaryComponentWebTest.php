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
use Tests\TestCase;

/**
 * Panel Web Gaji/Tunjangan (/panel/perusahaan/gaji-tunjangan). Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=SalaryComponentWebTest
 */
class SalaryComponentWebTest extends TestCase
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

    private function akun(Company $c, string $kode, string $tipe): int
    {
        return (int) $this->in($c, fn () => app(AccountService::class)->create(['kode' => $kode, 'nama' => "Akun {$kode}", 'tipe' => $tipe], $this->owner))->id;
    }

    private function komponen(Company $c, string $kode, string $tipe = 'bpjs', ?int $akun = null, ?User $by = null): array
    {
        return $this->in($c, fn () => app(SalaryComponentService::class)->create(['kode' => $kode, 'nama' => "Komponen {$kode}", 'tipe' => $tipe, 'akun_id' => $akun], $by ?? $this->owner));
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/perusahaan/gaji-tunjangan')->assertRedirect(route('web.login'));
    }

    public function test_tambah_tunjangan_dengan_akun_beban(): void
    {
        $c = $this->company();
        $beban = $this->akun($c, 'T-BEB1', 'expense');

        $this->as($this->owner, $c)->post(route('web.hr.salary-components.store'), ['kode' => 'TJ-MKN', 'nama' => 'Tunjangan Makan', 'tipe' => 'tunjangan', 'akun_id' => $beban, 'kena_pajak' => 1])
            ->assertRedirect(route('web.hr.salary-components.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('salary_components', ['company_id' => $c->id, 'kode' => 'TJ-MKN', 'akun_id' => $beban, 'kena_pajak' => 1, 'is_aktif' => 1]);
        $this->as($this->owner, $c)->get(route('web.hr.salary-components.index'))->assertOk()->assertSee('Tunjangan Makan');
    }

    public function test_validasi_wajib_isi_dan_tipe_valid(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.hr.salary-components.store'), ['tipe' => 'ngawur'])->assertSessionHasErrors(['kode', 'nama', 'tipe']);
    }

    public function test_tunjangan_wajib_akun_dan_tipe_akun_harus_cocok(): void
    {
        $c = $this->company();
        $aset = $this->akun($c, 'T-AST1', 'asset');

        $this->as($this->owner, $c)->post(route('web.hr.salary-components.store'), ['kode' => 'TJ-1', 'nama' => 'Tanpa akun', 'tipe' => 'tunjangan'])->assertSessionHasErrors('form');
        $this->as($this->owner, $c)->post(route('web.hr.salary-components.store'), ['kode' => 'TJ-2', 'nama' => 'Akun salah', 'tipe' => 'tunjangan', 'akun_id' => $aset])->assertSessionHasErrors('form');
        $this->assertDatabaseMissing('salary_components', ['company_id' => $c->id, 'kode' => 'TJ-1']);
    }

    public function test_ubah_nama_dan_nonaktifkan(): void
    {
        $c = $this->company();
        $k = $this->komponen($c, 'BPJS-1');

        $this->as($this->owner, $c)->put(route('web.hr.salary-components.update', $k['id']), ['kode' => 'BPJS-1', 'nama' => 'BPJS Baru', 'tipe' => 'bpjs', 'is_aktif' => 0])
            ->assertRedirect(route('web.hr.salary-components.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('salary_components', ['id' => $k['id'], 'nama' => 'BPJS Baru', 'is_aktif' => 0]);
    }

    public function test_hapus_belum_dipakai_berhasil_dan_yang_terpakai_ditolak(): void
    {
        $c = $this->company();
        $bebas = $this->komponen($c, 'BPJS-A');
        $dipakai = $this->komponen($c, 'BPJS-B');
        $this->in($c, fn () => app(EmployeeService::class)->create([
            'kode' => 'E-1', 'nama' => 'Pegawai Uji', 'gaji_pokok' => '1000000', 'components' => [['component_id' => $dipakai['id'], 'nominal' => '50000']],
        ], $this->owner));

        $this->as($this->owner, $c)->delete(route('web.hr.salary-components.destroy', $bebas['id']))->assertSessionHas('success');
        $this->assertDatabaseMissing('salary_components', ['id' => $bebas['id']]);

        $this->as($this->owner, $c)->delete(route('web.hr.salary-components.destroy', $dipakai['id']))->assertSessionHas('error');
        $this->assertDatabaseHas('salary_components', ['id' => $dipakai['id']]);
    }

    public function test_komponen_perusahaan_lain_tidak_terlihat_dan_edit_404(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $kb = $this->komponen($b, 'RHS-B', 'bpjs', null, $other);

        $this->as($this->owner, $a)->get(route('web.hr.salary-components.index'))->assertDontSee('RHS-B');
        $this->as($this->owner, $a)->get(route('web.hr.salary-components.edit', $kb['id']))->assertNotFound();
        $this->as($this->owner, $a)->delete(route('web.hr.salary-components.destroy', $kb['id']))->assertNotFound();
        $this->assertDatabaseHas('salary_components', ['id' => $kb['id']]);
    }

    public function test_menu_menampilkan_gaji_tunjangan(): void
    {
        $c = $this->company();
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertSee('Gaji/Tunjangan');
    }
}
