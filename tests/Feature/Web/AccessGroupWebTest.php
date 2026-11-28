<?php

namespace Tests\Feature\Web;

use App\Models\Company;
use App\Models\User;
use App\Services\Platform\Actions\CreateCompany;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Panel Web batch 7: Akses Grup dan Aset per Lokasi.
 * Jalankan: php artisan test --filter=AccessGroupWebTest
 */
class AccessGroupWebTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Company $co;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        $this->co = app(CreateCompany::class)->handle($this->owner, [
            'nama' => 'PT Akses ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang',
        ]);
    }

    private function web(): static
    {
        return $this->actingAs($this->owner, 'web')->withSession(['active_company' => $this->co->public_id]);
    }

    private function roleId(string $nama): int
    {
        return (int) DB::table('roles')->where('nama', $nama)->value('id');
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/pengaturan/akses-grup')->assertRedirect(route('web.login'));
        $this->get('/panel/laporan/aset-per-lokasi')->assertRedirect(route('web.login'));
    }

    public function test_daftar_role_menampilkan_role_bawaan(): void
    {
        $this->web()->get('/panel/pengaturan/akses-grup')->assertOk()->assertSee('Owner')->assertSee('Kasir')->assertSee('Bawaan');
    }

    public function test_role_bawaan_hanya_bisa_dilihat(): void
    {
        $this->web()->get('/panel/pengaturan/akses-grup/' . $this->roleId('Kasir'))->assertOk()->assertSee('Hanya tampilan');
        $this->web()->put('/panel/pengaturan/akses-grup/' . $this->roleId('Kasir'), ['nama' => 'Kasir Baru', 'hak' => ['pelanggan:view']])
            ->assertSessionHasErrors('form');
    }

    public function test_tambah_ubah_dan_hapus_role_kustom(): void
    {
        $this->web()->get('/panel/pengaturan/akses-grup/baru')->assertOk()->assertSee('Simpan');
        $this->web()->post('/panel/pengaturan/akses-grup', ['nama' => 'Staf Piutang', 'hak' => ['pelanggan:view', 'faktur_penjualan:view']])
            ->assertSessionHasNoErrors();
        $id = $this->roleId('Staf Piutang');
        $this->assertGreaterThan(0, $id);
        $this->assertSame(2, DB::table('role_permissions')->where('role_id', $id)->count());

        $this->web()->get('/panel/pengaturan/akses-grup/' . $id)->assertOk()->assertSee('Staf Piutang');
        $this->web()->put('/panel/pengaturan/akses-grup/' . $id, ['nama' => 'Staf Piutang', 'hak' => ['pelanggan:view', 'pelanggan:create', 'faktur_penjualan:view']])
            ->assertSessionHasNoErrors();
        $this->assertSame(3, DB::table('role_permissions')->where('role_id', $id)->count());

        $this->web()->delete('/panel/pengaturan/akses-grup/' . $id)->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('roles')->where('id', $id)->count());
    }

    public function test_nama_role_kembar_dan_hak_tidak_dikenal_ditolak(): void
    {
        $this->web()->post('/panel/pengaturan/akses-grup', ['nama' => 'Owner', 'hak' => []])->assertSessionHasErrors('form');
        $this->web()->post('/panel/pengaturan/akses-grup', ['nama' => 'Role Aneh', 'hak' => ['tidak_ada:view']])->assertSessionHasErrors('form');
    }

    public function test_salin_role_mengisi_form(): void
    {
        $this->web()->get('/panel/pengaturan/akses-grup/baru?salin=' . $this->roleId('Kasir'))->assertOk()->assertSee('Kasir (salinan)');
    }

    public function test_aset_per_lokasi_tampil_dan_ada_di_daftar_laporan(): void
    {
        $this->web()->get('/panel/laporan/aset-per-lokasi')->assertOk()->assertSee('Aset per Lokasi')->assertSee('Belum ada aset aktif');
        $this->web()->get('/panel/laporan')->assertOk()->assertSee('Aset per Lokasi');
    }
}
