<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Company;
use App\Models\User;
use App\Services\Accounting\Ledger\AccountBalanceService;
use App\Services\Accounting\Periods\PeriodService;
use App\Services\Accounting\Reports\AgingReportService;
use App\Services\Accounting\Reports\FinancialStatementService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Stock\Ledger\StockLedgerService;
use App\Services\Stock\Masters\StockMasterService;
use App\Support\Web\Fmt;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * Batch A: Neraca, Laba Rugi, Neraca Saldo, Buku Besar, Arus Kas, Umur Piutang, Umur Utang, Kartu Stok (panel Web, hanya baca).
 * Skenario: Maret 2026 modal 5.000.000, penjualan 1.000.000, beban 300.000 (laba 700.000). Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=ReportBatchAWebTest
 */
class ReportBatchAWebTest extends TestCase
{
    use PanelTestHelpers;
    use RefreshDatabase;

    private Company $co;
    private int $item;
    private int $gudang;
    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        $this->co = $this->buatPerusahaan($this->owner, 'PT Laporan A');

        $this->jurnal($this->owner, $this->co, '2026-03-01', '1-1110', '3-1000', '5000000');
        $this->jurnal($this->owner, $this->co, '2026-03-10', '1-1110', '4-1000', '1000000');
        $this->jurnal($this->owner, $this->co, '2026-03-12', '6-2000', '1-1110', '300000');

        $this->in($this->co, function () {
            $m = app(StockMasterService::class);
            $unit = (int) $m->create('units', ['kode' => 'PCS', 'nama' => 'Pcs'], $this->owner)->id;
            $this->item = (int) $m->create('items', ['kode' => 'BRG-1', 'nama' => 'Barang Satu', 'tipe' => 'barang', 'unit_id' => $unit], $this->owner)->id;
            $this->gudang = (int) $m->create('warehouses', ['kode' => 'GU', 'nama' => 'Gudang Utama', 'is_default' => true], $this->owner)->id;
            app(StockLedgerService::class)->apply('uji_beli', 1, '2026-03-01', [['item_id' => $this->item, 'warehouse_id' => $this->gudang, 'arah' => 'in', 'qty' => '100', 'harga_satuan' => '600000']]);
        });
    }

    // ------------------------------------------------------------------ pembantu

    private function buatPerusahaan(User $owner, string $nama): Company
    {
        return app(CreateCompany::class)->handle($owner, ['nama' => $nama . ' ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang']);
    }

    /** Jurnal umum lewat panel (jalur sungguhan): debit akun $d, kredit akun $k, nominal sama. */
    private function jurnal(User $by, Company $c, string $tgl, string $d, string $k, string $nominal): void
    {
        $id = fn (string $kode) => (int) $this->in($c, fn () => Account::query()->where('kode', $kode)->value('id'));
        $this->as($by, $c)->post(route('web.ledger.journals.store'), [
            'tanggal' => $tgl, 'memo' => 'Uji',
            'lines' => [
                ['account_id' => $id($d), 'debit' => $nominal, 'kredit' => '', 'memo' => '', 'contact_id' => ''],
                ['account_id' => $id($k), 'debit' => '', 'kredit' => $nominal, 'memo' => '', 'contact_id' => ''],
            ],
        ])->assertSessionHasNoErrors();
    }

    private function periode(Company $c, string $tgl = '2026-03-15'): int
    {
        return (int) $this->in($c, fn () => app(PeriodService::class)->periodFor($tgl)->id);
    }

    private function insert(string $table, array $data, Company $c): int
    {
        $data['company_id'] = $c->id;
        foreach (['created_at', 'updated_at'] as $col) {
            if (! array_key_exists($col, $data) && Schema::hasColumn($table, $col)) {
                $data[$col] = now();
            }
        }

        return (int) DB::table($table)->insertGetId($data);
    }

    private function faktur(Company $c, string $kontakNama, string $nomor, string $jatuhTempo, string $total): void
    {
        $contact = $this->insert('contacts', ['kode' => 'K-' . (++$this->seq), 'nama' => $kontakNama, 'is_pelanggan' => true, 'is_pemasok' => false], $c);
        $this->insert('sales_invoices', [
            'public_id' => (string) Str::ulid(), 'nomor' => $nomor, 'tanggal' => '2026-09-01', 'jatuh_tempo' => $jatuhTempo,
            'status' => 'posted', 'contact_id' => $contact, 'total' => $total, 'sisa_tagihan' => $total,
        ], $c);
    }

    private const HALAMAN = [
        'neraca', 'laba-rugi', 'neraca-saldo', 'buku-besar', 'arus-kas', 'umur-piutang', 'umur-utang', 'kartu-stok',
    ];

    // ------------------------------------------------------------------ akses

    public function test_tamu_diarahkan_ke_login(): void
    {
        // setUp() memanggil as() (actingAs) untuk membuat jurnal, sehingga guard 'web' masih terautentikan.
        // Lepaskan dulu supaya benar-benar menguji tamu.
        $this->app['auth']->guard('web')->forgetUser();
        $this->flushSession();

        foreach (self::HALAMAN as $h) {
            $this->get("/panel/laporan/{$h}")->assertRedirect(route('web.login'));
        }
    }

    public function test_owner_boleh_membuka_semua_halaman(): void
    {
        foreach (self::HALAMAN as $h) {
            $this->as($this->owner, $this->co)->get("/panel/laporan/{$h}")->assertOk();
        }
    }

    public function test_kasir_hanya_umur_piutang_dan_kartu_stok(): void
    {
        $kasir = $this->anggota($this->co, 'Kasir');
        foreach (['neraca', 'laba-rugi', 'neraca-saldo', 'buku-besar', 'arus-kas', 'umur-utang'] as $h) {
            $this->as($kasir, $this->co)->get("/panel/laporan/{$h}")->assertForbidden();
        }
        $this->as($kasir, $this->co)->get('/panel/laporan/umur-piutang')->assertOk();
        $this->as($kasir, $this->co)->get('/panel/laporan/kartu-stok')->assertOk();
    }

    public function test_purchasing_hanya_umur_utang_dan_gudang_hanya_kartu_stok(): void
    {
        $pur = $this->anggota($this->co, 'Purchasing');
        $this->as($pur, $this->co)->get('/panel/laporan/umur-utang')->assertOk();
        $this->as($pur, $this->co)->get('/panel/laporan/umur-piutang')->assertForbidden();
        $this->as($pur, $this->co)->get('/panel/laporan/neraca')->assertForbidden();

        $gd = $this->anggota($this->co, 'Gudang');
        $this->as($gd, $this->co)->get('/panel/laporan/kartu-stok')->assertOk();
        $this->as($gd, $this->co)->get('/panel/laporan/umur-piutang')->assertForbidden();
        $this->as($gd, $this->co)->get('/panel/laporan/arus-kas')->assertForbidden();
    }

    public function test_daftar_laporan_dikelompokkan_dan_disaring_menurut_hak(): void
    {
        $this->as($this->owner, $this->co)->get('/panel/laporan')->assertOk()
            ->assertSee('Keuangan')->assertSee('Neraca Saldo')->assertSee('Laba Rugi')->assertSee('Umur Piutang')->assertSee('Umur Utang')->assertSee('Kartu Stok');

        $kasir = $this->anggota($this->co, 'Kasir');
        $this->as($kasir, $this->co)->get('/panel/laporan')->assertOk()
            ->assertSee('Umur Piutang')->assertSee('Kartu Stok')->assertDontSee('Neraca Saldo')->assertDontSee('Laba Rugi');
    }

    // ------------------------------------------------------------------ angka sama dengan service

    public function test_neraca_menampilkan_angka_yang_sama_dengan_service(): void
    {
        $p = $this->periode($this->co);
        $bs = $this->in($this->co, fn () => app(FinancialStatementService::class)->balanceSheet(\App\Models\AccountingPeriod::query()->findOrFail($p), 'rinci'));
        $this->assertSame('5700000.0000', $bs['aset']['total']['jumlah']); // pegangan skenario

        $this->as($this->owner, $this->co)->get("/panel/laporan/neraca?period_id={$p}&mode=rinci")->assertOk()
            ->assertSee(Fmt::rp($bs['aset']['total']['jumlah']))->assertSee('Rp 5.700.000')->assertSee('Rp 700.000')
            ->assertSee('Laba Berjalan')->assertSee('Seimbang');
    }

    public function test_neraca_dengan_pembanding_menampilkan_kolom_tambahan(): void
    {
        $p = $this->periode($this->co);
        $this->as($this->owner, $this->co)->get("/panel/laporan/neraca?period_id={$p}&bandingkan=sebelumnya")->assertOk()
            ->assertSee('Pembanding')->assertSee('Selisih');
    }

    public function test_laba_rugi_sama_dengan_service(): void
    {
        $p = $this->periode($this->co);
        $is = $this->in($this->co, function () use ($p) {
            $per = \App\Models\AccountingPeriod::query()->findOrFail($p);

            return app(FinancialStatementService::class)->incomeStatement($per, $per, 'rinci');
        });
        $this->assertSame('700000.0000', $is['laba_bersih']['jumlah']);

        $this->as($this->owner, $this->co)->get("/panel/laporan/laba-rugi?dari_period_id={$p}&sampai_period_id={$p}")->assertOk()
            ->assertSee('Laba Kotor')->assertSee('Laba Bersih')->assertSee(Fmt::rp($is['laba_bersih']['jumlah']))->assertSee('Rp 1.000.000')->assertSee('Rp 300.000');
    }

    public function test_laba_rugi_menolak_periode_akhir_lebih_awal(): void
    {
        $maret = $this->periode($this->co);
        $april = $this->periode($this->co, '2026-04-15');
        $this->as($this->owner, $this->co)->get("/panel/laporan/laba-rugi?dari_period_id={$april}&sampai_period_id={$maret}")
            ->assertSessionHasErrors('sampai_period_id');
    }

    public function test_neraca_saldo_sama_dengan_service_dan_seimbang(): void
    {
        $p = $this->periode($this->co);
        $tb = $this->in($this->co, fn () => app(AccountBalanceService::class)->trialBalance(\App\Models\AccountingPeriod::query()->findOrFail($p)));
        $this->assertTrue($tb['seimbang']);

        $this->as($this->owner, $this->co)->get("/panel/laporan/neraca-saldo?period_id={$p}")->assertOk()
            ->assertSee('Seimbang')->assertSee(Fmt::rp($tb['total']['akhir_debit']))->assertSee('1-1110');
    }

    public function test_buku_besar_menampilkan_ringkasan_akun(): void
    {
        $this->as($this->owner, $this->co)->get('/panel/laporan/buku-besar?dari=2026-03-01&sampai=2026-03-31')->assertOk()
            ->assertSee('1-1110')->assertSee('4-1000')->assertSee('Rp 5.700.000');
    }

    public function test_buku_besar_menolak_rentang_terbalik(): void
    {
        $this->as($this->owner, $this->co)->get('/panel/laporan/buku-besar?dari=2026-03-31&sampai=2026-03-01')->assertSessionHasErrors('sampai');
    }

    public function test_arus_kas_menampilkan_saldo_dari_service(): void
    {
        $this->as($this->owner, $this->co)->get('/panel/laporan/arus-kas?dari=2026-03-01&sampai=2026-03-31')->assertOk()
            ->assertSee('Aktivitas Operasi')->assertSee('Rp 5.700.000');
    }

    // ------------------------------------------------------------------ keadaan kosong

    public function test_laporan_keadaan_kosong_punya_pesan_dan_tombol_aksi(): void
    {
        $kosong = app(CreateCompany::class)->handle($this->owner, ['nama' => 'PT Kosong ' . uniqid(), 'is_pkp' => false, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang']);
        $p = $this->periode($kosong);

        $this->as($this->owner, $kosong)->get("/panel/laporan/neraca?period_id={$p}")->assertOk()->assertSee('Belum ada saldo pada periode ini')->assertSee('Buka Jurnal Umum');
        $this->as($this->owner, $kosong)->get('/panel/laporan/umur-piutang')->assertOk()->assertSee('Tidak ada piutang terbuka')->assertSee('Buka Faktur Penjualan');
        $this->as($this->owner, $kosong)->get('/panel/laporan/umur-utang')->assertOk()->assertSee('Tidak ada utang terbuka');
        $this->as($this->owner, $kosong)->get('/panel/laporan/kartu-stok')->assertOk()->assertSee('Pilih barang dan gudang');
    }

    // ------------------------------------------------------------------ umur piutang

    public function test_umur_piutang_sama_dengan_service_dan_masuk_bucket_31_60(): void
    {
        $this->faktur($this->co, 'Pelanggan Satu', 'INV-A-1', '2026-10-01', '3000000');
        $svc = $this->in($this->co, fn () => app(AgingReportService::class)->aging('piutang', '2026-11-27', 'ringkas'));
        $this->assertSame('3000000.0000', $svc['total']['buckets']['d31_60']);

        $this->as($this->owner, $this->co)->get('/panel/laporan/umur-piutang?per_tanggal=2026-11-27')->assertOk()
            ->assertSee('Pelanggan Satu')->assertSee(Fmt::rp($svc['total']['total']))->assertSee('31-60 hari');

        $this->as($this->owner, $this->co)->get('/panel/laporan/umur-piutang?per_tanggal=2026-11-27&mode=rinci')->assertOk()->assertSee('INV-A-1');
    }

    public function test_umur_piutang_filter_kontak_dan_validasi(): void
    {
        $this->faktur($this->co, 'Pelanggan Satu', 'INV-A-1', '2026-10-01', '3000000');
        $this->faktur($this->co, 'Pelanggan Dua', 'INV-A-2', '2026-10-01', '4000000');

        $this->as($this->owner, $this->co)->get('/panel/laporan/umur-piutang?per_tanggal=2026-11-27&kontak_kode=K-1')->assertOk()
            ->assertSee('Pelanggan Satu')->assertDontSee('Pelanggan Dua');
        $this->as($this->owner, $this->co)->get('/panel/laporan/umur-piutang?per_tanggal=bukan-tanggal')->assertSessionHasErrors('per_tanggal');
    }

    public function test_data_perusahaan_lain_tidak_bocor(): void
    {
        $lain = User::factory()->create()->fresh();
        $coB = $this->buatPerusahaan($lain, 'PT Lain');
        $this->jurnal($lain, $coB, '2026-03-05', '1-1110', '3-1000', '9999000');
        $this->faktur($coB, 'Pelanggan Rahasia', 'INV-B-1', '2026-10-01', '8888000');
        $pB = $this->periode($coB);

        $p = $this->periode($this->co);
        $this->as($this->owner, $this->co)->get("/panel/laporan/neraca?period_id={$p}")->assertOk()->assertDontSee('9.999.000');
        $this->as($this->owner, $this->co)->get('/panel/laporan/buku-besar?dari=2026-03-01&sampai=2026-03-31')->assertOk()->assertDontSee('9.999.000');
        $this->as($this->owner, $this->co)->get('/panel/laporan/umur-piutang?per_tanggal=2026-11-27')->assertOk()->assertDontSee('Pelanggan Rahasia')->assertDontSee('8.888.000');

        // id periode milik perusahaan lain ditolak, bukan dibaca
        $this->as($this->owner, $this->co)->get("/panel/laporan/neraca?period_id={$pB}")->assertSessionHasErrors('period_id');
        $this->as($this->owner, $this->co)->get("/panel/laporan/neraca-saldo?period_id={$pB}")->assertSessionHasErrors('period_id');
    }

    // ------------------------------------------------------------------ kartu stok

    public function test_kartu_stok_owner_melihat_hpp(): void
    {
        $this->as($this->owner, $this->co)->get("/panel/laporan/kartu-stok?item_id={$this->item}&warehouse_id={$this->gudang}&dari=2026-03-01&sampai=2026-03-31")->assertOk()
            ->assertSee('Barang Satu')->assertSee('HPP/unit')->assertSee('Rp 600.000')->assertSee('Rp 60.000.000');
    }

    public function test_kartu_stok_kasir_tanpa_hak_lihat_hpp_tidak_melihat_nilai(): void
    {
        $kasir = $this->anggota($this->co, 'Kasir');
        $this->as($kasir, $this->co)->get("/panel/laporan/kartu-stok?item_id={$this->item}&warehouse_id={$this->gudang}&dari=2026-03-01&sampai=2026-03-31")->assertOk()
            ->assertSee('Barang Satu')->assertSee('100')->assertDontSee('HPP/unit')->assertDontSee('Rp 600.000')->assertDontSee('Rp 60.000.000');
    }

    public function test_kartu_stok_validasi_pilihan_dan_barang_perusahaan_lain(): void
    {
        $this->as($this->owner, $this->co)->get('/panel/laporan/kartu-stok?item_id=' . $this->item)->assertSessionHasErrors('warehouse_id');
        $this->as($this->owner, $this->co)->get("/panel/laporan/kartu-stok?item_id=999999&warehouse_id={$this->gudang}")->assertSessionHasErrors('item_id');

        $lain = User::factory()->create()->fresh();
        $coB = $this->buatPerusahaan($lain, 'PT Gudang Lain');
        $itemB = $this->in($coB, function () use ($lain) {
            $m = app(StockMasterService::class);
            $unit = (int) $m->create('units', ['kode' => 'PCS', 'nama' => 'Pcs'], $lain)->id;

            return (int) $m->create('items', ['kode' => 'BRG-B', 'nama' => 'Barang Milik B', 'tipe' => 'barang', 'unit_id' => $unit], $lain)->id;
        });
        $this->as($this->owner, $this->co)->get("/panel/laporan/kartu-stok?item_id={$itemB}&warehouse_id={$this->gudang}")->assertSessionHasErrors('item_id');
    }

    public function test_kartu_stok_tanpa_mutasi_menampilkan_pesan(): void
    {
        $this->as($this->owner, $this->co)->get("/panel/laporan/kartu-stok?item_id={$this->item}&warehouse_id={$this->gudang}&dari=2026-06-01&sampai=2026-06-30")->assertOk()
            ->assertSee('Tidak ada mutasi stok');
    }
}
