<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Company;
use App\Models\User;
use App\Services\CashBank\BankAccounts\BankAccountService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Stock\Masters\StockMasterService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Panel Web laporan (hanya baca): Daftar Laporan, Histori Akun, Histori Bank, Barang per Gudang, SPT PPN, Log Aktivitas, Log Aktivitas Jurnal.
 * Jalankan: php artisan test --filter=ReportWebTest
 */
class ReportWebTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Company $co;
    private int $akunKas;
    private int $bank;
    private int $item;
    private int $gudang;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        $this->co = app(CreateCompany::class)->handle($this->owner, [
            'nama' => 'PT Laporan ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang',
        ]);
        $this->in(function () {
            $this->akunKas = (int) Account::query()->where('kode', '1-1120')->value('id');
            $this->bank = (int) app(BankAccountService::class)->create(['account_id' => $this->akunKas, 'nama_bank' => 'BCA', 'no_rekening' => '123'], $this->owner)->id;
            $svc = app(StockMasterService::class);
            $unit = (int) $svc->create('units', ['kode' => 'PCS', 'nama' => 'Pcs'], $this->owner)->id;
            $this->item = (int) $svc->create('items', ['kode' => 'BRG-1', 'nama' => 'Barang Satu', 'tipe' => 'barang', 'unit_id' => $unit], $this->owner)->id;
            $this->gudang = (int) $svc->create('warehouses', ['kode' => 'GU', 'nama' => 'Gudang Utama', 'is_default' => true], $this->owner)->id;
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

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/laporan')->assertRedirect(route('web.login'));
    }

    public function test_daftar_laporan_menampilkan_tautan(): void
    {
        $this->web()->get('/panel/laporan')->assertOk()->assertSee('Histori Akun')->assertSee('SPT PPN');
    }

    public function test_histori_akun_tanpa_dan_dengan_akun(): void
    {
        $this->web()->get('/panel/laporan/histori-akun')->assertOk()->assertSee('Tampilkan');
        $this->web()->get('/panel/laporan/histori-akun?account_id=' . $this->akunKas . '&dari=2026-01-01&sampai=2026-12-31')->assertOk()->assertSee('Saldo awal');
    }

    public function test_histori_bank_dengan_rekening(): void
    {
        $this->web()->get('/panel/laporan/histori-bank?rekening_id=' . $this->bank . '&dari=2026-01-01&sampai=2026-12-31')->assertOk()->assertSee('Saldo akhir');
    }

    public function test_barang_per_gudang_menampilkan_saldo_bertanda_minimum(): void
    {
        $this->web()->post('/panel/persediaan/stok-minimum', ['item_id' => $this->item, 'warehouse_id' => $this->gudang, 'stok_minimum' => '5'])->assertSessionHasNoErrors();
        $this->web()->get('/panel/laporan/barang-per-gudang')->assertOk()->assertSee('Barang Satu')->assertSee('Gudang Utama');
    }

    public function test_spt_ppn_tampil_untuk_masa_berjalan(): void
    {
        $this->web()->get('/panel/laporan/spt-ppn?masa=' . now()->format('Y-m') . '&rinci=1')->assertOk()->assertSee('PPN Keluaran');
        $this->web()->get('/panel/laporan/spt-ppn?masa=bukan-bulan')->assertSessionHasErrors('masa');
    }

    public function test_log_aktivitas_dan_log_jurnal_tampil(): void
    {
        $this->web()->get('/panel/laporan/log-aktivitas')->assertOk()->assertSee('Log Aktivitas');
        $this->web()->get('/panel/laporan/log-jurnal')->assertOk()->assertSee('Log Aktivitas Jurnal');
    }
}
