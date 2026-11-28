<?php

namespace Tests\Feature\Web;

use App\Models\Company;
use App\Models\User;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Stock\Masters\StockMasterService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Panel Web Pemenuhan Pesanan (hanya baca).
 * Jalankan: php artisan test --filter=OrderFulfillmentWebTest
 */
class OrderFulfillmentWebTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Company $co;
    private int $item;
    private int $gudang;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        $this->co = app(CreateCompany::class)->handle($this->owner, [
            'nama' => 'PT Pemenuhan ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang',
        ]);
        app(CurrentCompany::class)->runAs($this->co, function () {
            $svc = app(StockMasterService::class);
            $unit = (int) $svc->create('units', ['kode' => 'PCS', 'nama' => 'Pcs'], $this->owner)->id;
            $this->item = (int) $svc->create('items', ['kode' => 'BRG-1', 'nama' => 'Barang Satu', 'tipe' => 'barang', 'unit_id' => $unit], $this->owner)->id;
            $this->gudang = (int) $svc->create('warehouses', ['kode' => 'GU', 'nama' => 'Gudang Utama', 'is_default' => true], $this->owner)->id;
        });
    }

    private function web(): static
    {
        return $this->actingAs($this->owner, 'web')->withSession(['active_company' => $this->co->public_id]);
    }

    private function pesanan(string $status, string $sisa): void
    {
        $now = now()->toDateTimeString();
        $id = DB::table('sales_orders')->insertGetId([
            'public_id' => (string) Str::ulid(), 'company_id' => $this->co->id, 'nomor' => 'SO-TES-1', 'tanggal' => '2026-02-01',
            'status' => $status, 'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('sales_orders_lines')->insert([
            'company_id' => $this->co->id, 'sales_order_id' => $id, 'line_no' => 1, 'item_id' => $this->item, 'warehouse_id' => $this->gudang,
            'qty' => '10', 'qty_terpenuhi' => (string) (10 - (float) $sisa), 'qty_sisa' => $sisa, 'qty_dikirim' => '0',
        ]);
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/persediaan/pemenuhan-pesanan')->assertRedirect(route('web.login'));
    }

    public function test_halaman_kosong_tampil(): void
    {
        $this->web()->get('/panel/persediaan/pemenuhan-pesanan')->assertOk()->assertSee('Pemenuhan Pesanan')->assertSee('Tidak ada pesanan');
    }

    public function test_pesanan_open_dengan_sisa_tampil_dan_stok_kurang_ditandai(): void
    {
        $this->pesanan('open', '10');
        $this->web()->get('/panel/persediaan/pemenuhan-pesanan')->assertOk()->assertSee('SO-TES-1')->assertSee('Barang Satu')->assertSee('Kurang 10');
        $this->web()->get('/panel/persediaan/pemenuhan-pesanan?hanya_kurang=1&warehouse_id=' . $this->gudang)->assertOk()->assertSee('SO-TES-1');
    }

    public function test_pesanan_closed_atau_draft_tidak_tampil(): void
    {
        $this->pesanan('closed', '0');
        $this->web()->get('/panel/persediaan/pemenuhan-pesanan')->assertOk()->assertDontSee('SO-TES-1');
    }

    public function test_filter_tidak_valid_ditolak(): void
    {
        $this->web()->get('/panel/persediaan/pemenuhan-pesanan?warehouse_id=abc')->assertSessionHasErrors('warehouse_id');
    }
}
