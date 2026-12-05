<?php

namespace Tests\Feature\Web;

use App\Exceptions\StockException;
use App\Models\Company;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\Accounting\Tax\TaxCodeService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Sales\Customers\CustomerService;
use App\Services\Sales\Orders\SalesOrderService;
use App\Services\Stock\Ledger\StockLedgerService;
use App\Services\Stock\Masters\StockMasterService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Patch B21 (field Faktur Penjualan, NIK Kontak) dan B22 (reservasi stok). Memerlukan MySQL asli.
 * Jalankan: php artisan test --filter=PenjualanReservasiWebTest
 */
class PenjualanReservasiWebTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Company $co;
    private int $item;
    private int $gudang;
    private int $customer;
    private int $penjual;
    private int $kategori;
    private int $kirim;
    private int $fob;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        $this->co = app(CreateCompany::class)->handle($this->owner, [
            'nama' => 'PT Reservasi ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang',
        ]);

        $this->in(function () {
            $m = app(StockMasterService::class);
            $ppn = app(TaxCodeService::class)->resolveByKode('PPN', '2026-03-10')->id;
            $unit = (int) $m->create('units', ['kode' => 'PCS', 'nama' => 'Pcs'], $this->owner)->id;
            $this->gudang = (int) $m->create('warehouses', ['kode' => 'GU', 'nama' => 'Gudang Utama', 'is_default' => true], $this->owner)->id;
            $this->item = (int) $m->create('items', [
                'kode' => 'BRS-5', 'nama' => 'Beras 5kg', 'unit_id' => $unit, 'harga_jual' => '1000000', 'harga_beli_standar' => '600000',
                'tax_code_jual_id' => $ppn, 'tax_code_beli_id' => $ppn,
            ], $this->owner)->id;
            $this->customer = (int) app(CustomerService::class)->create(['kode' => 'C-0001', 'nama' => 'CV Sinar Jaya'], $this->owner)['contact_id'];
            $this->penjual = (int) app(CustomerService::class)->create(['kode' => 'C-0002', 'nama' => 'Andi Penjual'], $this->owner)['contact_id'];
            app(StockLedgerService::class)->apply('uji_beli', 1, '2026-03-01', [['item_id' => $this->item, 'warehouse_id' => $this->gudang, 'arah' => 'in', 'qty' => '100', 'harga_satuan' => '600000']]);

            $now = now()->toDateTimeString();
            $this->kategori = (int) DB::table('sales_categories')->insertGetId(['company_id' => $this->co->id, 'kode' => 'RTL', 'nama' => 'Retail', 'is_aktif' => true, 'created_at' => $now, 'updated_at' => $now]);
            $this->kirim = (int) DB::table('shipping_methods')->insertGetId(['company_id' => $this->co->id, 'kode' => 'JNE', 'nama' => 'JNE Reguler', 'is_aktif' => true, 'created_at' => $now, 'updated_at' => $now]);
            $this->fob = (int) DB::table('fob_terms')->insertGetId(['company_id' => $this->co->id, 'kode' => 'FOB-D', 'nama' => 'FOB Tujuan', 'penanggung_jawab_kirim' => 'penjual', 'is_aktif' => true, 'created_at' => $now, 'updated_at' => $now]);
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

    private function fakturBody(array $extra = []): array
    {
        return array_merge([
            'tanggal' => '2026-03-10', 'contact_id' => $this->customer,
            'lines' => [['item_id' => $this->item, 'qty' => '1', 'harga' => '', 'diskon_persen' => '', 'tax_code_id' => '', 'warehouse_id' => '']],
        ], $extra);
    }

    private function faktur(): ?SalesInvoice
    {
        return $this->in(fn () => SalesInvoice::query()->latest('id')->first());
    }

    // ---------------------------------------------------------------- B21: field Faktur

    public function test_form_faktur_menampilkan_field_penjualan(): void
    {
        $this->web()->get('/panel/penjualan/faktur/baru')->assertOk()
            ->assertSee('Penjual (salesperson)')->assertSee('Kategori penjualan')->assertSee('Pengiriman')->assertSee('FOB')->assertSee('Jatuh tempo (manual)')
            ->assertSee('Retail')->assertSee('JNE Reguler')->assertSee('FOB Tujuan');
    }

    public function test_faktur_menyimpan_penjual_kategori_pengiriman_fob_dan_jatuh_tempo_manual(): void
    {
        $this->web()->post('/panel/penjualan/faktur', $this->fakturBody([
            'salesperson_id' => $this->penjual, 'sales_category_id' => $this->kategori, 'shipping_method_id' => $this->kirim,
            'fob_id' => $this->fob, 'jatuh_tempo' => '2026-04-30',
        ]))->assertSessionHasNoErrors();

        $inv = $this->faktur();
        $this->assertNotNull($inv);
        $this->assertSame($this->penjual, (int) $inv->salesperson_id);
        $this->assertSame($this->kategori, (int) $inv->sales_category_id);
        $this->assertSame($this->kirim, (int) $inv->shipping_method_id);
        $this->assertSame($this->fob, (int) $inv->fob_id);
        $this->assertSame('2026-04-30', $inv->jatuh_tempo->toDateString());

        $this->web()->get("/panel/penjualan/faktur/{$inv->id}")->assertOk()
            ->assertSee('Andi Penjual')->assertSee('Retail')->assertSee('JNE Reguler')->assertSee('FOB Tujuan')->assertSee('30/04/2026');
    }

    public function test_penjual_ikut_pelanggan_bila_dikosongkan(): void
    {
        DB::table('customers')->where('company_id', $this->co->id)->where('contact_id', $this->customer)->update(['salesperson_id' => $this->penjual]);

        $this->web()->post('/panel/penjualan/faktur', $this->fakturBody(['salesperson_id' => '']))->assertSessionHasNoErrors();

        $this->assertSame($this->penjual, (int) $this->faktur()->salesperson_id);
    }

    public function test_jatuh_tempo_manual_sebelum_tanggal_faktur_ditolak(): void
    {
        $this->web()->post('/panel/penjualan/faktur', $this->fakturBody(['jatuh_tempo' => '2026-03-01']));

        $this->assertNull($this->faktur());
    }

    public function test_id_yang_tidak_ada_di_perusahaan_ditolak_tanpa_error_database(): void
    {
        $this->web()->post('/panel/penjualan/faktur', $this->fakturBody(['fob_id' => 999999]));
        $this->assertNull($this->faktur());

        $this->web()->post('/panel/penjualan/faktur', $this->fakturBody(['salesperson_id' => 999999]));
        $this->assertNull($this->faktur());
    }

    public function test_tanpa_field_baru_faktur_tetap_tersimpan_seperti_semula(): void
    {
        $this->web()->post('/panel/penjualan/faktur', $this->fakturBody())->assertSessionHasNoErrors();

        $inv = $this->faktur();
        $this->assertNotNull($inv);
        $this->assertNull($inv->sales_category_id);
        $this->assertNull($inv->fob_id);
        $this->assertSame('2026-03-10', $inv->jatuh_tempo->toDateString());
    }

    // ---------------------------------------------------------------- B21: NIK Kontak

    public function test_nik_nama_kontak_dan_ponsel_tersimpan_di_kontak(): void
    {
        $id = $this->in(fn () => (int) app(CustomerService::class)->create([
            'kode' => 'C-0009', 'nama' => 'Budi Perorangan', 'nik' => '3404010101010001', 'nama_kontak' => 'Budi', 'ponsel' => '081234567890',
        ], $this->owner)['contact_id']);

        $row = DB::table('contacts')->where('id', $id)->first();
        $this->assertSame('3404010101010001', $row->nik);
        $this->assertSame('Budi', $row->nama_kontak);
        $this->assertSame('081234567890', $row->ponsel);
    }

    // ---------------------------------------------------------------- B22: reservasi stok

    /** @return int id baris pesanan */
    private function pesananBaris(string $qty): int
    {
        $so = $this->in(function () use ($qty) {
            $svc = app(SalesOrderService::class);
            $o = $svc->create(['tanggal' => '2026-03-10', 'contact_id' => $this->customer, 'lines' => [['item_id' => $this->item, 'qty' => $qty, 'warehouse_id' => $this->gudang]]], $this->owner);

            return $svc->open($o->id, $this->owner);
        });

        return (int) DB::table('sales_orders_lines')->where('company_id', $this->co->id)->where('sales_order_id', $so->id)->value('id');
    }

    private function keluar(string $qty, int $ref): void
    {
        $this->in(fn () => app(StockLedgerService::class)->apply('uji_keluar', $ref, '2026-03-11', [['item_id' => $this->item, 'warehouse_id' => $this->gudang, 'arah' => 'out', 'qty' => $qty]]));
    }

    public function test_halaman_pemenuhan_menampilkan_kolom_dan_tombol_tahan(): void
    {
        $this->pesananBaris('10');

        $this->web()->get('/panel/persediaan/pemenuhan-pesanan')->assertOk()->assertSee('Ditahan')->assertSee('Tahan');
    }

    public function test_tahan_stok_menyimpan_reservasi_dan_lepas_menghapusnya(): void
    {
        $line = $this->pesananBaris('10');

        $this->web()->post("/panel/persediaan/pemenuhan-pesanan/{$line}/tahan", ['qty' => '10'])->assertSessionHas('success');
        $this->assertSame('10.0000', (string) DB::table('stock_reservations')->where('sales_order_line_id', $line)->value('qty'));

        $this->web()->delete("/panel/persediaan/pemenuhan-pesanan/{$line}/tahan")->assertSessionHas('success');
        $this->assertSame(0, DB::table('stock_reservations')->count());
    }

    public function test_tahan_melebihi_sisa_pesanan_atau_stok_tersedia_ditolak(): void
    {
        $a = $this->pesananBaris('10');
        $this->web()->post("/panel/persediaan/pemenuhan-pesanan/{$a}/tahan", ['qty' => '11'])->assertSessionHas('error');
        $this->assertSame(0, DB::table('stock_reservations')->count());

        $this->web()->post("/panel/persediaan/pemenuhan-pesanan/{$a}/tahan", ['qty' => '10'])->assertSessionHas('success');
        $b = $this->pesananBaris('95');
        $this->web()->post("/panel/persediaan/pemenuhan-pesanan/{$b}/tahan", ['qty' => '95'])->assertSessionHas('error'); // tersedia hanya 90
        $this->web()->post("/panel/persediaan/pemenuhan-pesanan/{$b}/tahan", ['qty' => '90'])->assertSessionHas('success');
    }

    public function test_stok_yang_ditahan_tidak_bisa_dikeluarkan_transaksi_lain(): void
    {
        $line = $this->pesananBaris('10');
        $this->web()->post("/panel/persediaan/pemenuhan-pesanan/{$line}/tahan", ['qty' => '10'])->assertSessionHas('success');

        try {
            $this->keluar('95', 10); // saldo 100, ditahan 10, tersedia 90
            $this->fail('Seharusnya ditolak karena stok ditahan.');
        } catch (StockException $e) {
            $this->assertSame('insufficient_stock', $e->errorCode);
        }

        $this->keluar('90', 11); // sebanyak yang tersedia masih boleh
        $this->assertSame('10.0000', (string) DB::table('stock_balances')->where('item_id', $this->item)->value('qty_saldo'));
    }

    public function test_tahanan_lepas_otomatis_saat_pesanan_ditutup(): void
    {
        $line = $this->pesananBaris('10');
        $this->web()->post("/panel/persediaan/pemenuhan-pesanan/{$line}/tahan", ['qty' => '10'])->assertSessionHas('success');
        DB::table('sales_orders')->where('company_id', $this->co->id)->update(['status' => 'closed']);

        $this->keluar('100', 12); // tanpa tahanan efektif, seluruh stok boleh keluar
        $this->assertSame('0.0000', (string) DB::table('stock_balances')->where('item_id', $this->item)->value('qty_saldo'));
    }

    public function test_perusahaan_lain_tidak_bisa_menahan_baris_pesanan_ini(): void
    {
        $line = $this->pesananBaris('10');
        $other = app(CreateCompany::class)->handle($this->owner, ['nama' => 'PT Lain ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang']);

        $this->actingAs($this->owner, 'web')->withSession(['active_company' => $other->public_id])
            ->post("/panel/persediaan/pemenuhan-pesanan/{$line}/tahan", ['qty' => '5'])->assertSessionHas('error');
        $this->assertSame(0, DB::table('stock_reservations')->count());
    }
}
