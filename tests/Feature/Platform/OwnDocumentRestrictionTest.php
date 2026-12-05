<?php

namespace Tests\Feature\Platform;

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\Accounting\Tax\TaxCodeService;
use App\Services\Platform\Access\AccessGroupService;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Sales\Customers\CustomerService;
use App\Services\Sales\Invoices\SalesInvoiceService;
use App\Services\Stock\Masters\StockMasterService;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Regresi A3: hak "hanya miliknya" harus berlaku untuk daftar, lihat, ubah, dan hapus, bukan hanya posting/void/approval.
 * - hak "view" hanya_miliknya  -> OwnDocumentScope: dokumen orang lain tidak ditemukan (daftar, lihat, dan semua aksi per id)
 * - "view" semua + "update"/"delete" hanya_miliknya (desain peran bawaan) -> middleware feature(.web) menolak 403 per dokumen
 * Memerlukan MySQL asli. Jalankan: php artisan test --filter=OwnDocumentRestrictionTest
 */
class OwnDocumentRestrictionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $a;
    private User $b;
    private Company $co;
    private int $customer;
    private int $item;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);

        $this->owner = User::factory()->create()->fresh();
        $this->co = app(CreateCompany::class)->handle($this->owner, ['nama' => 'PT Milik ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang']);
        $this->ctx($this->owner);

        $m = app(StockMasterService::class);
        $unit = (int) $m->create('units', ['kode' => 'PCS', 'nama' => 'Pcs'], $this->owner)->id;
        $m->create('warehouses', ['kode' => 'GU', 'nama' => 'Gudang Utama', 'is_default' => true], $this->owner);
        $this->item = (int) $m->create('items', [
            'kode' => 'JSA-1', 'nama' => 'Jasa Uji', 'unit_id' => $unit, 'tipe' => 'jasa', 'harga_jual' => '100000',
            'tax_code_jual_id' => app(TaxCodeService::class)->resolveByKode('PPN', '2026-03-10')->id,
        ], $this->owner)->id;
        $this->customer = (int) app(CustomerService::class)->create(['kode' => 'C-1', 'nama' => 'CV Uji'], $this->owner)['contact_id'];
        $this->a = User::factory()->create()->fresh();
        $this->b = User::factory()->create()->fresh();
    }

    private function ctx(User $u): void
    {
        app(CurrentCompany::class)->set($this->co, CompanyUser::where(['company_id' => $this->co->id, 'user_id' => $u->id])->firstOrFail());
        app(PermissionChecker::class)->flush();
    }

    /** Buat peran khusus perusahaan; $grants: [fitur, aksi, hanya_miliknya]. */
    private function role(string $nama, array $grants): int
    {
        $this->ctx($this->owner);

        return (int) app(AccessGroupService::class)->create([
            'nama' => $nama,
            'grants' => array_map(fn ($g) => ['fitur' => $g[0], 'aksi' => $g[1], 'hanya_miliknya' => $g[2]], $grants),
        ], $this->owner)->id;
    }

    private function join(User $u, int $roleId): void
    {
        CompanyUser::create(['company_id' => $this->co->id, 'user_id' => $u->id, 'status' => 'active', 'role_id' => $roleId]);
    }

    private function draft(User $by): int
    {
        $this->ctx($this->owner);

        return (int) app(SalesInvoiceService::class)->create([
            'tanggal' => '2026-03-10', 'contact_id' => $this->customer, 'lines' => [['item_id' => $this->item, 'qty' => '1']],
        ], $by)->id;
    }

    private function web(User $u): static
    {
        return $this->actingAs($u, 'web')->withSession(['active_company' => $this->co->public_id]);
    }

    public function test_view_hanya_miliknya_menyembunyikan_dokumen_orang_lain_di_semua_query(): void
    {
        $role = $this->role('Sales Sendiri', [['faktur_penjualan', 'view', true], ['faktur_penjualan', 'create', false], ['faktur_penjualan', 'update', true], ['faktur_penjualan', 'delete', true]]);
        $this->join($this->a, $role);
        $this->join($this->b, $role);
        $milikA = $this->draft($this->a);
        $milikB = $this->draft($this->b);

        $this->ctx($this->a);
        $this->assertSame(1, SalesInvoice::query()->count());
        $this->assertSame($milikA, (int) SalesInvoice::query()->value('id'));
        $this->expectException(ModelNotFoundException::class);
        SalesInvoice::query()->findOrFail($milikB);
    }

    public function test_view_hanya_miliknya_lihat_ubah_hapus_dokumen_orang_lain_ditolak_di_web(): void
    {
        $role = $this->role('Sales Sendiri', [['faktur_penjualan', 'view', true], ['faktur_penjualan', 'update', true], ['faktur_penjualan', 'delete', true]]);
        $this->join($this->a, $role);
        $this->join($this->b, $role);
        $milikA = $this->draft($this->a);
        $milikB = $this->draft($this->b);

        $this->web($this->a)->get(route('web.trade.sales_invoice.show', $milikA))->assertOk();
        $this->web($this->a)->get(route('web.trade.sales_invoice.show', $milikB))->assertNotFound();
        $this->web($this->a)->delete(route('web.trade.sales_invoice.destroy', $milikB))->assertNotFound();

        $this->ctx($this->owner);
        $this->assertNotNull(SalesInvoice::query()->find($milikB), 'Draf orang lain tidak boleh terhapus.');
    }

    public function test_view_semua_tetapi_ubah_dan_hapus_hanya_miliknya_ditolak_per_dokumen(): void
    {
        $role = $this->role('Lihat Semua Ubah Sendiri', [['faktur_penjualan', 'view', false], ['faktur_penjualan', 'update', true], ['faktur_penjualan', 'delete', true]]);
        $this->join($this->a, $role);
        $this->join($this->b, $role);
        $milikA = $this->draft($this->a);
        $milikB = $this->draft($this->b);

        $this->web($this->a)->get(route('web.trade.sales_invoice.show', $milikB))->assertOk(); // boleh melihat
        $this->web($this->a)->put(route('web.trade.sales_invoice.update', $milikB), [])->assertForbidden();
        $this->web($this->a)->delete(route('web.trade.sales_invoice.destroy', $milikB))->assertForbidden();
        $this->web($this->a)->get(route('web.trade.sales_invoice.edit', $milikB))->assertForbidden();

        $this->ctx($this->owner);
        $this->assertNotNull(SalesInvoice::query()->find($milikB));

        $this->web($this->a)->delete(route('web.trade.sales_invoice.destroy', $milikA))->assertRedirect(route('web.trade.sales_invoice.index'));
        $this->ctx($this->owner);
        $this->assertNull(SalesInvoice::query()->find($milikA), 'Draf milik sendiri boleh dihapus.');
    }

    public function test_api_ubah_dokumen_orang_lain_ditolak_dengan_kode_khusus(): void
    {
        $role = $this->role('Lihat Semua Ubah Sendiri', [['faktur_penjualan', 'view', false], ['faktur_penjualan', 'update', true]]);
        $this->join($this->a, $role);
        $milikB = $this->draft($this->owner);

        \Laravel\Sanctum\Sanctum::actingAs($this->a);
        $this->withHeader('X-Company-Id', $this->co->public_id)->putJson('/api/v1/sales-invoices/' . $milikB, [])
            ->assertForbidden()->assertJsonPath('code', 'forbidden_own_only');
    }

    public function test_tanpa_pembatasan_owner_dan_sistem_melihat_semuanya(): void
    {
        $role = $this->role('Sales Sendiri', [['faktur_penjualan', 'view', true]]);
        $this->join($this->a, $role);
        $this->draft($this->a);
        $this->draft($this->owner);

        $this->ctx($this->owner);
        $this->assertSame(2, SalesInvoice::query()->count());

        app(CurrentCompany::class)->runAs($this->co, function () {
            $this->assertNull(app(PermissionChecker::class)->ownerRestriction('faktur_penjualan'));
            $this->assertSame(2, SalesInvoice::query()->count());
        });
    }
}
