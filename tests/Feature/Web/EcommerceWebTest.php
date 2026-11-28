<?php

namespace Tests\Feature\Web;

use App\Models\Company;
use App\Models\User;
use App\Services\Accounting\Tax\TaxCodeService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Sales\Customers\CustomerService;
use App\Services\Stock\Masters\StockMasterService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * SmartLink e-Commerce toko sendiri: panel (/panel/penjualan/e-commerce) dan API pesanan (/api/v1/store/orders).
 * Memerlukan MySQL asli. Jalankan: php artisan test --filter=EcommerceWebTest
 */
class EcommerceWebTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Company $co;
    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        $this->co = app(CreateCompany::class)->handle($this->owner, [
            'nama' => 'PT Toko ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang',
        ]);
        $this->in(function () {
            $m = app(StockMasterService::class);
            $ppn = app(TaxCodeService::class)->resolveByKode('PPN', '2026-03-10')->id;
            $unit = (int) $m->create('units', ['kode' => 'PCS', 'nama' => 'Pcs'], $this->owner)->id;
            $m->create('warehouses', ['kode' => 'GU', 'nama' => 'Gudang Utama', 'is_default' => true], $this->owner);
            $m->create('items', ['kode' => 'BRS-5', 'nama' => 'Beras 5kg', 'unit_id' => $unit, 'harga_jual' => '100000', 'harga_beli_standar' => '60000', 'tax_code_jual_id' => $ppn, 'tax_code_beli_id' => $ppn], $this->owner);
            $this->customer = (int) app(CustomerService::class)->create(['kode' => 'C-WEB', 'nama' => 'Pelanggan Toko Online'], $this->owner)['contact_id'];
        });
    }

    private function in(callable $fn): mixed
    {
        return app(CurrentCompany::class)->runAs($this->co, $fn);
    }

    private function web(): static
    {
        return $this->actingAs($this->owner, 'web')->withSession(['active_company' => $this->co->public_id]);
    }

    /** @return string kunci API utuh dari flash sesi */
    private function koneksi(string $kode = 'nexora-web'): string
    {
        $r = $this->web()->post(route('web.sales.ecommerce.store'), ['nama' => 'Nexora Web', 'toko_id' => $kode, 'contact_id' => $this->customer]);
        $r->assertRedirect(route('web.sales.ecommerce.index'))->assertSessionHas('api_key');

        return (string) session('api_key');
    }

    private function kirim(string $key, array $body)
    {
        return $this->withHeaders(['X-Store-Key' => $key])->postJson('/api/v1/store/orders', $body);
    }

    private function pesanan(string $oid = 'TO-1001'): array
    {
        return ['order_id' => $oid, 'tanggal' => '2026-03-10', 'pembeli' => 'Budi', 'telepon' => '0812', 'items' => [['kode' => 'BRS-5', 'qty' => '2', 'harga' => '65000']]];
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/penjualan/e-commerce')->assertRedirect(route('web.login'));
    }

    public function test_buat_koneksi_menyimpan_hash_bukan_kunci(): void
    {
        $key = $this->koneksi();
        [$id, $secret] = explode('.', $key, 2);

        $row = DB::table('ecommerce_connections')->find((int) $id);
        $this->assertSame('toko_sendiri', $row->platform);
        $this->assertSame(hash('sha256', $secret), $row->token_hash);
        $this->assertNull($row->token_terenkripsi);
        $this->assertSame(substr($secret, -4), $row->token_hint);
        // kunci utuh hanya tampil sekali (flash sesi): permintaan pertama menampilkannya, berikutnya tidak
        $this->web()->get(route('web.sales.ecommerce.index'))->assertOk()->assertSee($secret);
        $this->web()->get(route('web.sales.ecommerce.index'))->assertOk()->assertSee('Nexora Web')->assertSee('••••' . substr($secret, -4))->assertDontSee($secret);
    }

    public function test_kode_toko_ganda_dan_pelanggan_tidak_valid_ditolak(): void
    {
        $this->koneksi('toko-a');

        $this->web()->post(route('web.sales.ecommerce.store'), ['nama' => 'X', 'toko_id' => 'toko-a', 'contact_id' => $this->customer])->assertSessionHasErrors('form');
        $this->web()->post(route('web.sales.ecommerce.store'), ['nama' => 'X', 'toko_id' => 'toko-b', 'contact_id' => 999999])->assertSessionHasErrors('form');
        $this->web()->post(route('web.sales.ecommerce.store'), ['nama' => 'X', 'toko_id' => 'spasi salah', 'contact_id' => $this->customer])->assertSessionHasErrors('toko_id');
        $this->assertSame(1, DB::table('ecommerce_connections')->count());
    }

    public function test_api_pesanan_menjadi_pesanan_penjualan_open_dan_idempoten(): void
    {
        $key = $this->koneksi();

        $r = $this->kirim($key, $this->pesanan())->assertCreated()->assertJsonPath('data.created', true)->assertJsonPath('data.status', 'open');
        $soId = (int) $r->json('data.sales_order_id');
        $so = DB::table('sales_orders')->find($soId);
        $this->assertSame('open', $so->status);
        $this->assertSame((int) $this->customer, (int) $so->contact_id);
        $this->assertStringContainsString('TO-1001', (string) $so->memo);
        $this->assertSame('65000.0000', (string) DB::table('sales_orders_lines')->where('sales_order_id', $soId)->value('harga'));
        $this->assertNotEmpty($r->json('data.nomor'));

        $this->kirim($key, $this->pesanan())->assertOk()->assertJsonPath('data.created', false)->assertJsonPath('data.sales_order_id', $soId);
        $this->assertSame(1, DB::table('sales_orders')->count());
        $this->assertSame(1, DB::table('ecommerce_orders')->count());

        $this->web()->get(route('web.sales.ecommerce.index'))->assertSee('TO-1001');
    }

    public function test_harga_kosong_memakai_harga_jual_barang(): void
    {
        $key = $this->koneksi();

        $r = $this->kirim($key, ['order_id' => 'TO-2', 'tanggal' => '2026-03-10', 'items' => [['kode' => 'BRS-5', 'qty' => '1']]])->assertCreated();
        $this->assertSame('100000.0000', (string) DB::table('sales_orders_lines')->where('sales_order_id', $r->json('data.sales_order_id'))->value('harga'));
    }

    public function test_kunci_salah_nonaktif_dan_setelah_rotasi_ditolak(): void
    {
        $key = $this->koneksi();
        [$id] = explode('.', $key, 2);

        $this->kirim('ngawur', $this->pesanan())->assertUnauthorized();
        $this->withHeaders([])->postJson('/api/v1/store/orders', $this->pesanan())->assertUnauthorized();
        $this->kirim($id . '.' . str_repeat('a', 40), $this->pesanan())->assertUnauthorized();

        $this->web()->post(route('web.sales.ecommerce.toggle', $id))->assertSessionHas('success');
        $this->kirim($key, $this->pesanan())->assertUnauthorized();
        $this->web()->post(route('web.sales.ecommerce.toggle', $id));

        $this->web()->post(route('web.sales.ecommerce.rotate', $id))->assertSessionHas('api_key');
        $baru = (string) session('api_key');
        $this->assertNotSame($key, $baru);
        $this->kirim($key, $this->pesanan())->assertUnauthorized();
        $this->kirim($baru, $this->pesanan())->assertCreated();
    }

    public function test_barang_tidak_dikenal_dan_data_tidak_valid_ditolak_tanpa_menyimpan(): void
    {
        $key = $this->koneksi();

        $this->kirim($key, ['order_id' => 'TO-3', 'items' => [['kode' => 'TIDAK-ADA', 'qty' => '1']]])->assertStatus(422)->assertJsonValidationErrors(['items.0.kode']);
        $this->kirim($key, ['order_id' => 'TO-4', 'items' => [['kode' => 'BRS-5', 'qty' => 'abc']]])->assertStatus(422);
        $this->kirim($key, ['items' => []])->assertStatus(422);
        $this->assertSame(0, DB::table('sales_orders')->count());
        $this->assertSame(0, DB::table('ecommerce_orders')->count());
    }

    public function test_impor_csv_menggabungkan_baris_dan_melaporkan_galat(): void
    {
        $key = $this->koneksi();
        [$id] = explode('.', $key, 2);
        $csv = "order_id;tanggal;kode_barang;qty;harga;pembeli\nA1;2026-03-10;BRS-5;2;;Siti\nA1;2026-03-10;BRS-5;1;90000;Siti\nA2;2026-03-10;XXX;1;;Anto\n";

        $this->web()->post(route('web.sales.ecommerce.import.store'), [
            'connection_id' => $id, 'berkas' => UploadedFile::fake()->createWithContent('pesanan.csv', $csv),
        ])->assertRedirect(route('web.sales.ecommerce.import'))->assertSessionHas('success');

        $hasil = session('hasil');
        $this->assertSame(1, $hasil['dibuat']);
        $this->assertArrayHasKey('A2', $hasil['galat']);
        $this->assertSame(1, DB::table('sales_orders')->count());
        $this->assertSame(2, DB::table('sales_orders_lines')->count());
    }

    public function test_impor_csv_tanpa_kolom_wajib_ditolak(): void
    {
        $key = $this->koneksi();
        [$id] = explode('.', $key, 2);

        $this->web()->post(route('web.sales.ecommerce.import.store'), [
            'connection_id' => $id, 'berkas' => UploadedFile::fake()->createWithContent('x.csv', "foo,bar\n1,2\n"),
        ])->assertSessionHasErrors('form');
    }

    public function test_menu_menampilkan_e_commerce(): void
    {
        $this->web()->get(route('web.dashboard'))->assertSee('SmartLink e-Commerce');
    }
}
