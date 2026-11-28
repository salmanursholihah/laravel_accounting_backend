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
 * Panel Web Karyawan (/panel/perusahaan/karyawan). Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=EmployeeWebTest
 */
class EmployeeWebTest extends TestCase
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

    private function komponen(Company $c, string $kode, ?User $by = null): array
    {
        return $this->in($c, fn () => app(SalaryComponentService::class)->create(['kode' => $kode, 'nama' => "Komponen {$kode}", 'tipe' => 'bpjs'], $by ?? $this->owner));
    }

    private function pegawai(Company $c, string $kode, string $nama = 'Pegawai Uji', array $extra = [], ?User $by = null): array
    {
        return $this->in($c, fn () => app(EmployeeService::class)->create(['kode' => $kode, 'nama' => $nama, 'gaji_pokok' => '1000000'] + $extra, $by ?? $this->owner));
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/perusahaan/karyawan')->assertRedirect(route('web.login'));
    }

    public function test_tambah_karyawan_dengan_kontak_baru_dan_komponen(): void
    {
        $c = $this->company();
        $k1 = $this->komponen($c, 'BPJS-1');
        $k2 = $this->komponen($c, 'BPJS-2');

        $this->as($this->owner, $c)->post(route('web.hr.employees.store'), [
            'kode' => 'E-001', 'nama' => 'Siti Aminah', 'nik' => '3401000000000001', 'jabatan' => 'Staf', 'departemen' => 'Keuangan',
            'tanggal_masuk' => '2026-02-01', 'gaji_pokok' => '5000000', 'status' => 'aktif',
            'komponen' => [$k1['id'] => '250000', $k2['id'] => ''],
        ])->assertRedirect(route('web.hr.employees.index'))->assertSessionHas('success');

        $e = DB::table('employees')->where('company_id', $c->id)->first();
        $this->assertSame('Staf', $e->jabatan);
        $this->assertDatabaseHas('contacts', ['company_id' => $c->id, 'kode' => 'E-001', 'is_karyawan' => 1]);
        $this->assertSame(1, DB::table('employee_components')->where('employee_id', $e->id)->count());
        $this->assertDatabaseHas('employee_components', ['employee_id' => $e->id, 'component_id' => $k1['id']]);
        $this->as($this->owner, $c)->get(route('web.hr.employees.index'))->assertOk()->assertSee('Siti Aminah');
    }

    public function test_tambah_karyawan_dari_kontak_yang_sudah_ada(): void
    {
        $c = $this->company();
        $kontak = $this->in($c, fn () => app(ContactService::class)->create(['kode' => 'K-EXT', 'nama' => 'Kontak Lama'], $this->owner));

        $this->as($this->owner, $c)->post(route('web.hr.employees.store'), ['contact_id' => $kontak['id'], 'jabatan' => 'Kasir', 'gaji_pokok' => '3000000'])
            ->assertRedirect(route('web.hr.employees.index'));

        $this->assertDatabaseHas('employees', ['company_id' => $c->id, 'contact_id' => $kontak['id'], 'jabatan' => 'Kasir']);
        $this->assertDatabaseHas('contacts', ['id' => $kontak['id'], 'is_karyawan' => 1]);

        // kontak yang sama tidak bisa dijadikan karyawan dua kali
        $this->as($this->owner, $c)->post(route('web.hr.employees.store'), ['contact_id' => $kontak['id']])->assertSessionHasErrors('form');
    }

    public function test_validasi_wajib_kode_nama_atau_kontak_dan_tanggal_valid(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.hr.employees.store'), ['tanggal_masuk' => 'bukan-tanggal'])->assertSessionHasErrors(['kode', 'nama', 'tanggal_masuk']);
    }

    public function test_ubah_data_kontak_kepegawaian_dan_lepas_komponen(): void
    {
        $c = $this->company();
        $k1 = $this->komponen($c, 'BPJS-1');
        $p = $this->pegawai($c, 'E-UBH', 'Nama Lama', ['components' => [['component_id' => $k1['id'], 'nominal' => '100000']]]);

        $this->as($this->owner, $c)->put(route('web.hr.employees.update', $p['id']), [
            'kode' => 'E-UBH', 'nama' => 'Nama Baru', 'jabatan' => 'Manajer', 'gaji_pokok' => '7000000', 'status' => 'nonaktif',
            'komponen' => [$k1['id'] => ''],
        ])->assertRedirect(route('web.hr.employees.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('contacts', ['company_id' => $c->id, 'kode' => 'E-UBH', 'nama' => 'Nama Baru']);
        $this->assertDatabaseHas('employees', ['id' => $p['id'], 'jabatan' => 'Manajer', 'status' => 'nonaktif']);
        $this->assertSame(0, DB::table('employee_components')->where('employee_id', $p['id'])->count());
    }

    public function test_hapus_karyawan_melepas_penanda_karyawan_pada_kontak(): void
    {
        $c = $this->company();
        $p = $this->pegawai($c, 'E-DEL');

        $this->as($this->owner, $c)->delete(route('web.hr.employees.destroy', $p['id']))->assertSessionHas('success');

        $this->assertDatabaseMissing('employees', ['id' => $p['id']]);
        $this->assertDatabaseHas('contacts', ['id' => $p['contact_id'], 'is_karyawan' => 0]);
    }

    public function test_karyawan_perusahaan_lain_tidak_terlihat_dan_edit_404(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $pb = $this->pegawai($b, 'RHS-B', 'Rahasia B', [], $other);

        $this->as($this->owner, $a)->get(route('web.hr.employees.index'))->assertDontSee('Rahasia B');
        $this->as($this->owner, $a)->get(route('web.hr.employees.edit', $pb['id']))->assertNotFound();
        $this->as($this->owner, $a)->delete(route('web.hr.employees.destroy', $pb['id']))->assertNotFound();
        $this->assertDatabaseHas('employees', ['id' => $pb['id']]);
    }

    public function test_menu_menampilkan_karyawan(): void
    {
        $c = $this->company();
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertSee('Karyawan');
    }
}
