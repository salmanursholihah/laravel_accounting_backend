<?php

namespace Tests\Feature\Web;

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\ItemRequest;
use App\Models\PaymentOrder;
use App\Models\PurchaseInvoice;
use App\Models\StockAdjustment;
use App\Models\StockOpnameOrder;
use App\Models\StockOpnameResult;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderAddition;
use App\Services\Accounting\ChartOfAccounts\AccountService;
use App\Services\Accounting\ChartOfAccounts\SystemAccountService;
use App\Services\Accounting\Posting\PostingOrchestrator;
use App\Services\Accounting\Tax\TaxCodeService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Purchasing\Invoices\PurchaseInvoiceService;
use App\Services\Purchasing\Suppliers\SupplierService;
use App\Services\Stock\Ledger\StockLedgerService;
use App\Services\Stock\Masters\StockMasterService;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Panel Web dokumen Persediaan + Perintah Pembayaran (batch dokumen 3): Permintaan Barang, Pemindahan Barang, Penyesuaian Persediaan,
 * Perintah Stok Opname, Hasil Stok Opname, Pekerjaan Pesanan, Penambahan Bahan Baku, Perintah Pembayaran. Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=StockDocumentWebTest
 */
class StockDocumentWebTest extends TestCase
{
    use RefreshDatabase;

    private const PATHS = [
        'persediaan/permintaan-barang', 'persediaan/pemindahan-barang', 'persediaan/penyesuaian', 'persediaan/perintah-opname',
        'persediaan/hasil-opname', 'persediaan/pekerjaan-pesanan', 'persediaan/penambahan-bahan', 'pembelian/perintah-pembayaran',
    ];

    private User $owner;
    private Company $co;
    private int $unit;
    private int $gudang;   // GU (bawaan)
    private int $gudang2;  // GB
    private int $item;     // BRS-5, stok awal 100 di GU
    private int $hasil;    // barang jadi untuk Pekerjaan Pesanan
    private int $supplier; // contact_id
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        $this->co = app(CreateCompany::class)->handle($this->owner, [
            'nama' => 'PT Gudang ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang',
        ]);

        $this->in(function () {
            $m = app(StockMasterService::class);
            $ppn = app(TaxCodeService::class)->resolveByKode('PPN', '2026-03-10')->id;
            $this->unit = (int) $m->create('units', ['kode' => 'PCS', 'nama' => 'Pcs'], $this->owner)->id;
            $this->gudang = (int) $m->create('warehouses', ['kode' => 'GU', 'nama' => 'Gudang Utama', 'is_default' => true], $this->owner)->id;
            $this->gudang2 = (int) $m->create('warehouses', ['kode' => 'GB', 'nama' => 'Gudang Cabang'], $this->owner)->id;
            $this->item = (int) $m->create('items', [
                'kode' => 'BRS-5', 'nama' => 'Beras 5kg', 'unit_id' => $this->unit, 'harga_jual' => '1000000', 'harga_beli_standar' => '600000',
                'tax_code_jual_id' => $ppn, 'tax_code_beli_id' => $ppn,
            ], $this->owner)->id;
            $this->hasil = (int) $m->create('items', [
                'kode' => 'ROTI-1', 'nama' => 'Roti Jadi', 'unit_id' => $this->unit, 'harga_jual' => '20000', 'harga_beli_standar' => '10000',
            ], $this->owner)->id;
            $this->supplier = (int) app(SupplierService::class)->create(['kode' => 'S-0001', 'nama' => 'PT Pemasok Jaya'], $this->owner)['contact_id'];
            // Template dagang tidak punya Barang Dalam Proses (hanya manufaktur): petakan akun sistemnya untuk Pekerjaan Pesanan.
            $wip = app(AccountService::class)->create(['kode' => '1-1320', 'nama' => 'Barang Dalam Proses', 'tipe' => 'asset'], $this->owner);
            app(SystemAccountService::class)->map('barang_dalam_proses', (int) $wip->id, (int) $this->owner->id);
            app(StockLedgerService::class)->apply('uji_beli', 1, '2026-03-01', [['item_id' => $this->item, 'warehouse_id' => $this->gudang, 'arah' => 'in', 'qty' => '100', 'harga_satuan' => '600000']]);
        });
    }

    // ----------------------------------------------------------------------------- pembantu

    private function in(callable $fn): mixed
    {
        return app(CurrentCompany::class)->runAs($this->co, $fn);
    }

    /** runAs() mengosongkan keanggotaan, padahal cek hak orkestrator membacanya: pasang keanggotaan pemilik di dalam closure runAs. */
    private function asMember(): void
    {
        $m = CompanyUser::query()->where('company_id', $this->co->id)->where('user_id', $this->owner->id)->firstOrFail();
        app(CurrentCompany::class)->set($this->co, $m);
    }

    private function reload(Model $m): Model
    {
        return $this->in(fn () => $m->newQuery()->findOrFail($m->getKey()));
    }

    private function web(): static
    {
        return $this->actingAs($this->owner, 'web')->withSession(['active_company' => $this->co->public_id]);
    }

    /** Bila respons bukan redirect (mis. 500), ulangi permintaan tanpa penanganan galat supaya exception aslinya tercetak di laporan. */
    private function jelaskan(\Illuminate\Testing\TestResponse $r, callable $ulang, string $apa): void
    {
        if ($r->baseResponse instanceof \Illuminate\Http\RedirectResponse) {
            return;
        }
        $status = $r->getStatusCode();
        $this->withoutExceptionHandling();
        try {
            $ulang();
        } catch (\Throwable $e) {
            $this->withExceptionHandling();
            $this->fail("{$apa}: HTTP {$status}, " . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        }
        $this->withExceptionHandling();
        $this->fail("{$apa}: respons HTTP {$status} bukan redirect (tanpa exception).");
    }

    /** Posting lewat Web; bila ditolak, pesan galat orkestrator ikut tercetak di laporan tes. */
    private function posting(string $url): void
    {
        $r = $this->web()->post($url);
        $this->jelaskan($r, fn () => $this->web()->post($url), "Posting {$url}");
        $err = $r->baseResponse->getSession()?->get('error');
        $this->assertNull($err, "Posting ditolak: {$err}");
        $r->assertSessionHas('success');
    }

    private function saldo(int $item, int $gudang): float
    {
        return (float) DB::table('stock_balances')->where('company_id', $this->co->id)->where('item_id', $item)->where('warehouse_id', $gudang)->value('qty_saldo');
    }

    /** Buat Draft lewat formulir Web lalu kembalikan modelnya. */
    private function draft(string $path, string $modelClass, array $payload): Model
    {
        $r = $this->web()->post("/panel/{$path}", $payload);
        $this->jelaskan($r, fn () => $this->web()->post("/panel/{$path}", $payload), "Buat draft /panel/{$path}");
        $r->assertSessionHasNoErrors();

        return $this->in(fn () => $modelClass::query()->orderByDesc('id')->firstOrFail());
    }

    private function transferDraft(string $qty = '10'): StockTransfer
    {
        return $this->draft('persediaan/pemindahan-barang', StockTransfer::class, [
            'tanggal' => '2026-03-10', 'gudang_asal_id' => $this->gudang, 'gudang_tujuan_id' => $this->gudang2, 'memo' => 'Uji',
            'lines' => [['item_id' => $this->item, 'qty' => $qty, 'deskripsi' => ''], ['item_id' => '', 'qty' => '', 'deskripsi' => '']],
        ]);
    }

    private function purchaseInvoice(): PurchaseInvoice
    {
        $this->seq++;
        $this->web(); // pengguna harus login: cek hak orkestrator membaca keanggotaan dari pengguna yang sedang aktif

        return $this->in(function () {
            $inv = app(PurchaseInvoiceService::class)->create([
                'tanggal' => '2026-03-10', 'contact_id' => $this->supplier, 'no_faktur_pemasok' => 'INV-S-' . $this->seq, 'no_faktur_pajak' => '010.000-26.00000001',
                'lines' => [['item_id' => $this->item, 'qty' => '10']],
            ], $this->owner);
            $this->asMember();
            app(PostingOrchestrator::class)->post('purchase_invoice', $inv->id, $this->owner);

            return $inv->fresh();
        });
    }

    // ----------------------------------------------------------------------------- umum

    public function test_tamu_diarahkan_ke_login(): void
    {
        foreach (self::PATHS as $p) {
            $this->get("/panel/{$p}")->assertRedirect(route('web.login'));
        }
    }

    public function test_semua_halaman_daftar_tampil(): void
    {
        foreach (self::PATHS as $p) {
            $this->web()->get("/panel/{$p}")->assertOk();
        }
    }

    public function test_form_baru_memakai_komponen_baris_pemilih_perintah_dan_formulir_snapshot(): void
    {
        foreach (['persediaan/permintaan-barang', 'persediaan/pemindahan-barang', 'persediaan/penyesuaian', 'persediaan/pekerjaan-pesanan', 'persediaan/penambahan-bahan', 'pembelian/perintah-pembayaran'] as $p) {
            $this->web()->get("/panel/{$p}/baru")->assertOk()->assertSee('data-lines', false);
        }
        $this->web()->get('/panel/persediaan/hasil-opname/baru')->assertOk()->assertSee('Langkah 1', false)->assertDontSee('data-lines', false);
        $this->web()->get('/panel/persediaan/perintah-opname/baru')->assertOk()->assertSee('Cakupan barang', false)->assertDontSee('data-lines', false);
    }

    public function test_menu_samping_memuat_delapan_dokumen_baru(): void
    {
        $html = $this->web()->get('/panel')->assertOk()->getContent();
        foreach (['Permintaan Barang', 'Pemindahan Barang', 'Penyesuaian Persediaan', 'Perintah Stok Opname', 'Hasil Stok Opname', 'Pekerjaan Pesanan', 'Penambahan Bahan Baku', 'Perintah Pembayaran'] as $label) {
            $this->assertStringContainsString($label, $html);
        }
    }

    // ----------------------------------------------------------------------------- Permintaan Barang (alur Open)

    public function test_permintaan_barang_draft_dibuka_lalu_ditutup(): void
    {
        $r = $this->draft('persediaan/permintaan-barang', ItemRequest::class, [
            'tanggal' => '2026-03-10', 'kebutuhan_tanggal' => '2026-03-20', 'warehouse_id' => '', 'keterangan' => 'Uji',
            'lines' => [['item_id' => $this->item, 'qty' => '5', 'deskripsi' => ''], ['item_id' => '', 'qty' => '']],
        ]);
        $this->assertSame('draft', $r->status);
        $this->assertNull($r->nomor);
        $this->assertCount(1, $this->in(fn () => $r->lines()->get()));

        $this->web()->post("/panel/persediaan/permintaan-barang/{$r->id}/open")->assertSessionHas('success');
        $r = $this->reload($r);
        $this->assertSame('open', $r->status);
        $this->assertNotNull($r->nomor);

        $this->web()->get("/panel/persediaan/permintaan-barang/{$r->id}")->assertOk()->assertSee($r->nomor);
        $this->web()->post("/panel/persediaan/permintaan-barang/{$r->id}/tutup")->assertSessionHas('success');
        $this->assertSame('closed', $this->reload($r)->status);
    }

    public function test_permintaan_barang_batal_butuh_alasan_dan_dokumen_open_tidak_bisa_diubah(): void
    {
        $r = $this->draft('persediaan/permintaan-barang', ItemRequest::class, [
            'tanggal' => '2026-03-10', 'lines' => [['item_id' => $this->item, 'qty' => '5']],
        ]);
        $this->web()->post("/panel/persediaan/permintaan-barang/{$r->id}/open")->assertSessionHas('success');

        $this->web()->post("/panel/persediaan/permintaan-barang/{$r->id}/batal", ['alasan' => ''])->assertSessionHasErrors('alasan');
        $this->web()->post("/panel/persediaan/permintaan-barang/{$r->id}/batal", ['alasan' => 'Tidak jadi'])->assertSessionHas('success');
        $this->assertSame('canceled', $this->reload($r)->status);

        $this->web()->get("/panel/persediaan/permintaan-barang/{$r->id}/ubah")->assertRedirect()->assertSessionHas('error');
    }

    public function test_draft_bisa_diubah_dan_dihapus(): void
    {
        $r = $this->draft('persediaan/permintaan-barang', ItemRequest::class, ['tanggal' => '2026-03-10', 'lines' => [['item_id' => $this->item, 'qty' => '5']]]);
        $this->web()->get("/panel/persediaan/permintaan-barang/{$r->id}/ubah")->assertOk()->assertSee('data-lines', false);
        $this->web()->put("/panel/persediaan/permintaan-barang/{$r->id}", [
            'version' => $r->version, 'tanggal' => '2026-03-11', 'lines' => [['item_id' => $this->item, 'qty' => '8']],
        ])->assertSessionHasNoErrors();
        $this->assertEquals(8.0, (float) $this->in(fn () => $r->lines()->first()->qty));

        $this->web()->delete("/panel/persediaan/permintaan-barang/{$r->id}")->assertSessionHas('success');
        $this->assertNull($this->in(fn () => ItemRequest::query()->find($r->id)));
    }

    // ----------------------------------------------------------------------------- Pemindahan Barang

    public function test_pemindahan_barang_diposting_memindahkan_stok_lalu_void(): void
    {
        $t = $this->transferDraft('10');
        $this->assertSame('draft', $t->status);

        $this->posting("/panel/persediaan/pemindahan-barang/{$t->id}/posting");
        $t = $this->reload($t);
        $this->assertSame('posted', $t->status);
        $this->assertNotNull($t->nomor);
        $this->assertEquals(90.0, $this->saldo($this->item, $this->gudang));
        $this->assertEquals(10.0, $this->saldo($this->item, $this->gudang2));

        $this->web()->get("/panel/persediaan/pemindahan-barang/{$t->id}")->assertOk()->assertSee($t->nomor);

        $this->web()->post("/panel/persediaan/pemindahan-barang/{$t->id}/void", ['alasan' => ''])->assertSessionHasErrors('alasan');
        $this->web()->post("/panel/persediaan/pemindahan-barang/{$t->id}/void", ['alasan' => 'Salah input'])->assertSessionHas('success');
        $this->assertSame('void', $this->reload($t)->status);
        $this->assertEquals(100.0, $this->saldo($this->item, $this->gudang));
    }

    public function test_pemindahan_gudang_sama_ditolak_dan_dokumen_posted_tidak_bisa_diubah(): void
    {
        $this->web()->post('/panel/persediaan/pemindahan-barang', [
            'tanggal' => '2026-03-10', 'gudang_asal_id' => $this->gudang, 'gudang_tujuan_id' => $this->gudang, 'lines' => [['item_id' => $this->item, 'qty' => '1']],
        ])->assertSessionHasErrors('gudang_tujuan_id');

        $t = $this->transferDraft('5');
        $this->posting("/panel/persediaan/pemindahan-barang/{$t->id}/posting");
        $this->web()->get("/panel/persediaan/pemindahan-barang/{$t->id}/ubah")->assertRedirect()->assertSessionHas('error');
        $this->web()->delete("/panel/persediaan/pemindahan-barang/{$t->id}")->assertSessionHas('error');
    }

    public function test_pemindahan_melebihi_stok_gagal_diposting_dengan_pesan(): void
    {
        $t = $this->transferDraft('999');
        $this->web()->post("/panel/persediaan/pemindahan-barang/{$t->id}/posting")->assertSessionHas('error');
        $this->assertSame('draft', $this->reload($t)->status);
    }

    // ----------------------------------------------------------------------------- Penyesuaian Persediaan

    public function test_penyesuaian_selisih_minus_diposting_mengurangi_stok(): void
    {
        $a = $this->draft('persediaan/penyesuaian', StockAdjustment::class, [
            'tanggal' => '2026-03-10', 'warehouse_id' => $this->gudang, 'alasan' => 'Rusak', 'memo' => '',
            'lines' => [['item_id' => $this->item, 'qty_selisih' => '-5', 'harga_satuan' => '', 'deskripsi' => '']],
        ]);
        $this->assertSame('draft', $a->status);

        $this->posting("/panel/persediaan/penyesuaian/{$a->id}/posting");
        $this->assertSame('posted', $this->reload($a)->status);
        $this->assertEquals(95.0, $this->saldo($this->item, $this->gudang));
    }

    public function test_penyesuaian_selisih_nol_dan_alasan_kosong_ditolak(): void
    {
        $this->web()->post('/panel/persediaan/penyesuaian', [
            'tanggal' => '2026-03-10', 'warehouse_id' => $this->gudang, 'alasan' => 'Uji', 'lines' => [['item_id' => $this->item, 'qty_selisih' => '0']],
        ])->assertSessionHasErrors('form');

        $this->web()->post('/panel/persediaan/penyesuaian', [
            'tanggal' => '2026-03-10', 'warehouse_id' => $this->gudang, 'alasan' => '', 'lines' => [['item_id' => $this->item, 'qty_selisih' => '1']],
        ])->assertSessionHasErrors('alasan');
    }

    // ----------------------------------------------------------------------------- Perintah + Hasil Stok Opname

    public function test_perintah_opname_snapshot_lalu_hasil_diposting_menyelesaikan_perintah(): void
    {
        $this->web()->post('/panel/persediaan/perintah-opname', [
            'tanggal' => '2026-03-10', 'warehouse_id' => $this->gudang, 'catatan' => 'Akhir bulan', 'mode' => 'semua', 'item_ids' => [$this->hasil],
        ])->assertSessionHasNoErrors();

        $o = $this->in(fn () => StockOpnameOrder::query()->firstOrFail());
        $this->assertSame('berjalan', $o->status);
        $this->assertNotNull($o->nomor);
        $lines = $this->in(fn () => $o->lines()->get());
        $this->assertCount(1, $lines); // mode semua: hanya barang bersaldo, item_ids diabaikan
        $this->assertEquals(100.0, (float) $lines->first()->qty_sistem);

        $this->web()->get("/panel/persediaan/perintah-opname/{$o->id}")->assertOk()->assertSee($o->nomor)->assertSee('Isi Hasil Stok Opname');

        $this->web()->get("/panel/persediaan/hasil-opname/baru?perintah={$o->id}")->assertOk()->assertSee('Qty fisik', false)->assertDontSee('Langkah 1', false);
        $this->web()->post('/panel/persediaan/hasil-opname', [
            'order_id' => $o->id, 'tanggal' => '2026-03-11', 'memo' => '',
            'lines' => [['item_id' => $this->item, 'qty_fisik' => '97', 'harga_satuan' => '']],
        ])->assertSessionHasNoErrors();

        $h = $this->in(fn () => StockOpnameResult::query()->firstOrFail());
        $this->assertSame('draft', $h->status);
        $this->assertEquals(-3.0, (float) $this->in(fn () => $h->lines()->first()->qty_selisih));

        $this->posting("/panel/persediaan/hasil-opname/{$h->id}/posting");
        $this->assertSame('posted', $this->reload($h)->status);
        $this->assertSame('selesai', $this->reload($o)->status);
        $this->assertEquals(97.0, $this->saldo($this->item, $this->gudang));
    }

    public function test_hasil_opname_baris_tanpa_qty_fisik_dilewati_dan_perintah_tidak_berjalan_ditolak(): void
    {
        $this->web()->post('/panel/persediaan/perintah-opname', [
            'tanggal' => '2026-03-10', 'warehouse_id' => $this->gudang, 'mode' => 'pilihan', 'item_ids' => [$this->item],
        ])->assertSessionHasNoErrors();
        $o = $this->in(fn () => StockOpnameOrder::query()->firstOrFail());

        // Tidak ada baris terisi -> galat baris, bukan hasil kosong.
        $this->web()->post('/panel/persediaan/hasil-opname', [
            'order_id' => $o->id, 'tanggal' => '2026-03-11', 'lines' => [['item_id' => $this->item, 'qty_fisik' => '']],
        ])->assertSessionHasErrors('lines');

        $this->web()->post("/panel/persediaan/perintah-opname/{$o->id}/batal")->assertSessionHas('success');
        $this->assertSame('batal', $this->reload($o)->status);
        $this->web()->get("/panel/persediaan/hasil-opname/baru?perintah={$o->id}")->assertRedirect()->assertSessionHas('error');
    }

    public function test_perintah_opname_mode_pilihan_tanpa_barang_ditolak(): void
    {
        $this->web()->post('/panel/persediaan/perintah-opname', [
            'tanggal' => '2026-03-10', 'warehouse_id' => $this->gudang, 'mode' => 'pilihan',
        ])->assertSessionHasErrors('item_ids');
    }

    // ----------------------------------------------------------------------------- Pekerjaan Pesanan + Penambahan Bahan Baku

    public function test_pekerjaan_pesanan_diposting_lalu_penambahan_bahan_baku(): void
    {
        $wo = $this->draft('persediaan/pekerjaan-pesanan', WorkOrder::class, [
            'tanggal' => '2026-03-10', 'item_hasil_id' => $this->hasil, 'warehouse_hasil_id' => $this->gudang, 'qty_rencana' => '10', 'memo' => '',
            'materials' => [['item_id' => $this->item, 'warehouse_id' => $this->gudang, 'qty' => '5', 'deskripsi' => ''], ['item_id' => '', 'warehouse_id' => '', 'qty' => '']],
        ]);
        $this->assertSame('draft', $wo->status);
        $this->assertCount(1, $this->in(fn () => $wo->materials()->get()));

        $this->posting("/panel/persediaan/pekerjaan-pesanan/{$wo->id}/posting");
        $wo = $this->reload($wo);
        $this->assertSame('posted', $wo->status);
        $this->assertEquals(95.0, $this->saldo($this->item, $this->gudang));

        // Pekerjaan berjalan muncul di pilihan Penambahan Bahan Baku.
        $this->web()->get('/panel/persediaan/penambahan-bahan/baru')->assertOk()->assertSee($wo->nomor);

        $add = $this->draft('persediaan/penambahan-bahan', WorkOrderAddition::class, [
            'tanggal' => '2026-03-11', 'work_order_id' => $wo->id, 'memo' => '',
            'lines' => [['item_id' => $this->item, 'warehouse_id' => $this->gudang, 'qty' => '2', 'deskripsi' => '']],
        ]);
        $this->posting("/panel/persediaan/penambahan-bahan/{$add->id}/posting");
        $this->assertSame('posted', $this->reload($add)->status);
        $this->assertEquals(93.0, $this->saldo($this->item, $this->gudang));
        $this->web()->get("/panel/persediaan/penambahan-bahan/{$add->id}")->assertOk()->assertSee($wo->nomor);
    }

    public function test_pekerjaan_pesanan_tanpa_bahan_ditolak(): void
    {
        $this->web()->post('/panel/persediaan/pekerjaan-pesanan', [
            'tanggal' => '2026-03-10', 'item_hasil_id' => $this->hasil, 'warehouse_hasil_id' => $this->gudang, 'qty_rencana' => '10', 'materials' => [['item_id' => '', 'qty' => '']],
        ])->assertSessionHasErrors('materials');
    }

    public function test_penambahan_bahan_untuk_pekerjaan_belum_diposting_ditolak(): void
    {
        $wo = $this->draft('persediaan/pekerjaan-pesanan', WorkOrder::class, [
            'tanggal' => '2026-03-10', 'item_hasil_id' => $this->hasil, 'warehouse_hasil_id' => $this->gudang, 'qty_rencana' => '10',
            'materials' => [['item_id' => $this->item, 'warehouse_id' => $this->gudang, 'qty' => '5']],
        ]);
        $this->web()->post('/panel/persediaan/penambahan-bahan', [
            'tanggal' => '2026-03-11', 'work_order_id' => $wo->id, 'lines' => [['item_id' => $this->item, 'warehouse_id' => $this->gudang, 'qty' => '1']],
        ])->assertSessionHasErrors('form');
    }

    // ----------------------------------------------------------------------------- Perintah Pembayaran

    public function test_perintah_pembayaran_dibuka_eksekusi_tanpa_rekening_ditolak_lalu_dibatalkan(): void
    {
        $inv = $this->purchaseInvoice();
        $po = $this->draft('pembelian/perintah-pembayaran', PaymentOrder::class, [
            'tanggal_rencana' => '2026-03-15', 'rekening_id' => '', 'memo' => 'Minggu ini',
            'lines' => [['purchase_invoice_id' => $inv->id, 'nominal' => '1000'], ['purchase_invoice_id' => '', 'nominal' => '']],
        ]);
        $this->assertSame('draft', $po->status);

        // Daftar faktur di formulir berupa JSON, jadi garis miring pada nomor tertulis \/ di HTML.
        $this->web()->get('/panel/pembelian/perintah-pembayaran/baru')->assertOk()->assertSee(str_replace('/', '\\/', $inv->nomor), false);

        $this->web()->post("/panel/pembelian/perintah-pembayaran/{$po->id}/open")->assertSessionHas('success');
        $po = $this->reload($po);
        $this->assertSame('open', $po->status);
        $this->assertNotNull($po->nomor);

        $this->web()->post("/panel/pembelian/perintah-pembayaran/{$po->id}/eksekusi")->assertSessionHas('error');
        $this->assertSame('open', $this->reload($po)->status);

        $this->web()->get("/panel/pembelian/perintah-pembayaran/{$po->id}")->assertOk()->assertSee($inv->nomor);
        $this->web()->post("/panel/pembelian/perintah-pembayaran/{$po->id}/batal", ['alasan' => 'Ditunda'])->assertSessionHas('success');
        $this->assertSame('canceled', $this->reload($po)->status);
    }

    public function test_perintah_pembayaran_nominal_melebihi_sisa_ditolak(): void
    {
        $inv = $this->purchaseInvoice();
        $this->web()->post('/panel/pembelian/perintah-pembayaran', [
            'tanggal_rencana' => '2026-03-15', 'lines' => [['purchase_invoice_id' => $inv->id, 'nominal' => '999999999999']],
        ])->assertSessionHasErrors('form');
    }

    // ----------------------------------------------------------------------------- tenant

    public function test_dokumen_perusahaan_lain_tidak_bisa_dibuka(): void
    {
        $t = $this->transferDraft('1');
        $other = User::factory()->create()->fresh();
        $co2 = app(CreateCompany::class)->handle($other, ['nama' => 'PT Lain ' . uniqid(), 'is_pkp' => false, 'tanggal_mulai_pembukuan' => '2026-01-01']);

        $this->actingAs($other, 'web')->withSession(['active_company' => $co2->public_id])
            ->get("/panel/persediaan/pemindahan-barang/{$t->id}")->assertNotFound();
        $this->actingAs($other, 'web')->withSession(['active_company' => $co2->public_id])
            ->post("/panel/persediaan/pemindahan-barang/{$t->id}/posting")->assertStatus(404);
    }
}
