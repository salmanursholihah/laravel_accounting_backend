<?php

namespace Tests\Feature\Web;

use App\Models\Company;
use App\Models\User;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Purchasing\Suppliers\SupplierService;
use App\Services\Sales\Customers\CustomerService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Panel Web Pelanggan (/panel/penjualan/pelanggan) dan Pemasok (/panel/pembelian/pemasok).
 * Memerlukan MySQL asli (lihat Tests\TestCase). Belum dijalankan oleh penyusun; jalankan:
 *   php artisan test --filter=ContactMastersWebTest
 */
class ContactMastersWebTest extends TestCase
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
            'nama' => 'PT Kontak ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01',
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

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/penjualan/pelanggan')->assertRedirect(route('web.login'));
        $this->get('/panel/pembelian/pemasok')->assertRedirect(route('web.login'));
    }

    public function test_tambah_pelanggan_lalu_tampil_di_daftar(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.sales.customers.store'), [
            'kode' => 'C-001', 'nama' => 'Toko Maju', 'telepon' => '0812', 'limit_kredit' => '1500000', 'level_harga' => 2,
        ])->assertRedirect(route('web.sales.customers.index'))->assertSessionHas('success');

        $this->as($this->owner, $c)->get(route('web.sales.customers.index'))
            ->assertOk()->assertSee('Toko Maju')->assertSee('C-001');
        $this->assertDatabaseHas('customers', ['company_id' => $c->id, 'level_harga' => 2]);
    }

    public function test_kode_pelanggan_ganda_ditolak_dengan_pesan_form(): void
    {
        $c = $this->company();
        $data = ['kode' => 'C-001', 'nama' => 'A', 'limit_kredit' => '0', 'level_harga' => 1];

        $this->as($this->owner, $c)->post(route('web.sales.customers.store'), $data);
        $this->as($this->owner, $c)->post(route('web.sales.customers.store'), $data)->assertSessionHasErrors('form');
        $this->assertDatabaseCount('customers', 1);
    }

    public function test_validasi_pelanggan_kode_nama_dan_level_harga(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.sales.customers.store'), ['level_harga' => 99])
            ->assertSessionHasErrors(['kode', 'nama', 'level_harga']);
    }

    public function test_ubah_pelanggan_dan_nonaktifkan(): void
    {
        $c = $this->company();
        $row = $this->in($c, fn () => app(CustomerService::class)->create(['kode' => 'C-9', 'nama' => 'Lama'], $this->owner));

        $this->as($this->owner, $c)->put(route('web.sales.customers.update', $row['id']), [
            'kode' => 'C-9', 'nama' => 'Baru', 'limit_kredit' => '0', 'level_harga' => 1, 'is_aktif' => 0,
        ])->assertRedirect(route('web.sales.customers.index'));

        $this->assertDatabaseHas('contacts', ['id' => $row['contact_id'], 'nama' => 'Baru', 'is_aktif' => 0]);
    }

    public function test_pelanggan_perusahaan_lain_tidak_terlihat_dan_edit_404(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $rowB = $this->in($b, fn () => app(CustomerService::class)->create(['kode' => 'X-1', 'nama' => 'Rahasia B'], $other));

        $this->as($this->owner, $a)->get(route('web.sales.customers.index'))->assertOk()->assertDontSee('Rahasia B');
        $this->as($this->owner, $a)->get(route('web.sales.customers.edit', $rowB['id']))->assertNotFound();
    }

    public function test_tambah_dan_ubah_pemasok(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.purchasing.suppliers.store'), [
            'kode' => 'S-001', 'nama' => 'CV Pemasok', 'no_rekening' => '1234567',
        ])->assertRedirect(route('web.purchasing.suppliers.index'));

        $row = $this->in($c, fn () => app(SupplierService::class)->list('S-001', null)['data'][0]);
        $this->assertSame('1234567', $row['no_rekening']);

        $this->as($this->owner, $c)->put(route('web.purchasing.suppliers.update', $row['id']), [
            'kode' => 'S-001', 'nama' => 'CV Pemasok Baru', 'no_rekening' => '7654321',
        ])->assertRedirect(route('web.purchasing.suppliers.index'));

        $this->as($this->owner, $c)->get(route('web.purchasing.suppliers.index'))->assertSee('CV Pemasok Baru');
    }

    public function test_pemasok_perusahaan_lain_edit_404(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $rowB = $this->in($b, fn () => app(SupplierService::class)->create(['kode' => 'S-X', 'nama' => 'Pemasok B'], $other));

        $this->as($this->owner, $a)->get(route('web.purchasing.suppliers.edit', $rowB['id']))->assertNotFound();
    }

    public function test_menu_menampilkan_pelanggan_dan_pemasok_untuk_pemilik(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertSee('Pelanggan')->assertSee('Pemasok');
    }
}
