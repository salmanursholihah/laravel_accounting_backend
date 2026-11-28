<?php

namespace Tests\Feature\Web;

use App\Models\Company;
use App\Models\User;
use App\Services\Hr\Employees\EmployeeService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Panel Web Pencatatan Gaji (/panel/buku-besar/gaji).
 * Jalankan: php artisan test --filter=PayrollWebTest
 */
class PayrollWebTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/panel/buku-besar/gaji';

    private User $owner;
    private Company $co;
    private int $emp1;
    private int $emp2;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        $this->co = app(CreateCompany::class)->handle($this->owner, [
            'nama' => 'PT Gaji ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang',
        ]);
        app(CurrentCompany::class)->runAs($this->co, function () {
            $svc = app(EmployeeService::class);
            $svc->create(['kode' => 'E-1', 'nama' => 'Sari', 'gaji_pokok' => '3000000'], $this->owner);
            $svc->create(['kode' => 'E-2', 'nama' => 'Rudi', 'gaji_pokok' => '2000000'], $this->owner);
            $this->emp1 = (int) DB::table('employees')->where('company_id', $this->co->id)->orderBy('id')->value('id');
            $this->emp2 = (int) DB::table('employees')->where('company_id', $this->co->id)->orderByDesc('id')->value('id');
        });
    }

    private function web(): static
    {
        return $this->actingAs($this->owner, 'web')->withSession(['active_company' => $this->co->public_id]);
    }

    private function runRow(string $id): ?object
    {
        return DB::table('payroll_runs')->where('id', $id)->first();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(self::PATH)->assertRedirect(route('web.login'));
    }

    public function test_halaman_daftar_dan_form_tampil(): void
    {
        $this->web()->get(self::PATH)->assertOk()->assertSee('Pencatatan Gaji');
        $this->web()->get(self::PATH . '/baru')->assertOk()->assertSee('Simpan Draft');
    }

    public function test_draft_dari_semua_karyawan_aktif(): void
    {
        $this->web()->post(self::PATH, ['tanggal' => '2026-11-17', 'periode_gaji' => '2026-11', 'dari_karyawan' => '1'])->assertSessionHasNoErrors();
        $r = DB::table('payroll_runs')->first();
        $this->assertSame('draft', $r->status);
        $this->assertSame(2, DB::table('payroll_run_lines')->where('payroll_run_id', $r->id)->count());
        $this->assertSame('5000000.0000', (string) $r->total_bersih);
        $this->web()->get(self::PATH . '/' . $r->id)->assertOk()->assertSee('Draft')->assertSee('Sari');
        $this->web()->get(self::PATH)->assertOk()->assertSee('2026-11');
    }

    public function test_draft_baris_manual_dan_periode_ganda_ditolak(): void
    {
        $body = ['tanggal' => '2026-11-17', 'periode_gaji' => '2026-11', 'lines' => [['employee_id' => $this->emp1, 'gaji_pokok' => '3500000']]];
        $this->web()->post(self::PATH, $body)->assertSessionHasNoErrors();
        $this->assertSame('3500000.0000', (string) DB::table('payroll_runs')->value('total_bersih'));

        $this->web()->post(self::PATH, $body)->assertSessionHasErrors('form');
        $this->assertSame(1, DB::table('payroll_runs')->count());
    }

    public function test_tanpa_baris_dan_tanpa_isi_otomatis_ditolak(): void
    {
        $this->web()->post(self::PATH, ['tanggal' => '2026-11-17', 'periode_gaji' => '2026-11'])->assertSessionHasErrors('form');
        $this->web()->post(self::PATH, ['tanggal' => '2026-11-17', 'periode_gaji' => 'November'])->assertSessionHasErrors('periode_gaji');
    }

    public function test_ubah_dan_hapus_draft(): void
    {
        $this->web()->post(self::PATH, ['tanggal' => '2026-11-17', 'periode_gaji' => '2026-11', 'lines' => [['employee_id' => $this->emp1, 'gaji_pokok' => '']]])->assertSessionHasNoErrors();
        $id = (string) DB::table('payroll_runs')->value('id');
        $this->web()->get(self::PATH . "/{$id}/ubah")->assertOk()->assertSee('Simpan Draft');

        $this->web()->put(self::PATH . "/{$id}", [
            'version' => 1, 'tanggal' => '2026-11-18', 'periode_gaji' => '2026-11',
            'lines' => [['employee_id' => $this->emp1, 'gaji_pokok' => ''], ['employee_id' => $this->emp2, 'gaji_pokok' => '2500000']],
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('payroll_run_lines')->where('payroll_run_id', $id)->count());
        $this->assertSame('5500000.0000', (string) $this->runRow($id)->total_bersih);

        $this->web()->delete(self::PATH . "/{$id}")->assertSessionHasNoErrors();
        $this->assertNull($this->runRow($id));
    }

    public function test_posting_dan_void(): void
    {
        $this->web()->post(self::PATH, ['tanggal' => '2026-11-17', 'periode_gaji' => '2026-11', 'dari_karyawan' => '1'])->assertSessionHasNoErrors();
        $id = (string) DB::table('payroll_runs')->value('id');

        $this->web()->post(self::PATH . "/{$id}/posting")->assertSessionHas('success');
        $r = $this->runRow($id);
        $this->assertSame('posted', $r->status);
        $this->assertNotEmpty($r->nomor);
        $this->assertNotNull($r->journal_id);

        $this->web()->post(self::PATH . "/{$id}/void", ['alasan' => 'salah periode'])->assertSessionHas('success');
        $this->assertSame('void', $this->runRow($id)->status);
    }
}
