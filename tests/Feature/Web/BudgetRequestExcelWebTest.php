<?php

namespace Tests\Feature\Web;

use App\Models\BudgetRequest;
use App\Models\BudgetRequestItem;
use App\Models\Company;
use App\Models\Division;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;
use ZipArchive;

/**
 * Batch E: Excel per dokumen RAB (Tahunan dan Bulanan). Butuh MySQL.
 * Jalankan: php artisan test --filter=BudgetRequestExcelWebTest
 */
class BudgetRequestExcelWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    /** @return array{c:Company,div:int,admin:User,akun:int,plan:int,laptop:int,servis:int} RAB Tahunan 2027 final (sama dengan BudgetPrintWebTest). */
    private function siap(): array
    {
        $c = $this->company();
        $akun = $this->akun($c, '6-100', 'expense');
        $div = (int) $this->in($c, fn () => Division::create(['kode' => 'WEB', 'nama' => 'Web Development', 'is_aktif' => true]))->id;
        $admin = $this->anggota($c, 'Admin');
        DB::table('company_users')->where('company_id', $c->id)->where('user_id', $admin->id)->update(['division_id' => $div]);

        $this->as($admin, $c)->post(route('web.ledger.budget-plans.store'), [
            'tahun' => 2027, 'cadangan_persen' => '10', 'aksi' => 'ajukan',
            'items' => [
                ['kategori' => 'Hardware', 'uraian' => 'Laptop', 'volume' => '2', 'satuan' => 'Unit', 'harga_satuan' => '10000000', 'is_online' => '1', 'spesifikasi' => "Brand: Acer\n- RAM 16GB", 'sumber_harga' => 'Shopee'],
                ['kategori' => 'Maintenance', 'uraian' => 'Servis AC', 'volume' => '1', 'satuan' => 'Kali', 'harga_satuan' => '500000'],
            ],
        ])->assertSessionHasNoErrors();
        $plan = (int) BudgetRequest::withoutGlobalScopes()->orderByDesc('id')->value('id');
        $ids = BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $plan)->orderBy('urut')->pluck('id');
        $rows = [];
        foreach ($ids as $i => $id) {
            $rows[$i] = ['id' => $id, 'account_id' => $akun];
        }
        $this->as($this->owner, $c)->put(route('web.ledger.budget-plans.assign', $plan), ['akun' => $rows])->assertSessionHas('success');
        $this->as($this->owner, $c)->post(route('web.ledger.budget-requests.approve', $plan))->assertSessionHas('success');
        $this->assertDatabaseHas('budget_requests', ['id' => $plan, 'status' => 'disetujui']);

        return ['c' => $c, 'div' => $div, 'admin' => $admin, 'akun' => $akun, 'plan' => $plan, 'laptop' => (int) $ids[0], 'servis' => (int) $ids[1]];
    }

    /** RAB Bulanan (Laptop dari RAB Tahunan + Kabel HDMI di luar RAB), disetujui Akuntan lalu Owner. */
    private function bulananFinal(array $s): int
    {
        $akuntan = $this->anggota($s['c'], 'Akuntan');
        $this->as($s['admin'], $s['c'])->post(route('web.ledger.budget-monthly.store'), [
            'division_id' => $s['div'], 'tahun' => 2027, 'bulan' => 3, 'aksi' => 'ajukan',
            'plan' => [$s['laptop'] => ['pilih' => '1', 'volume' => '2', 'harga_satuan' => '11000000']],
            'items' => [['kategori' => 'Lain-lain', 'uraian' => 'Kabel HDMI', 'volume' => '3', 'satuan' => 'Pcs', 'harga_satuan' => '123000']],
        ])->assertSessionHasNoErrors();
        $id = (int) BudgetRequest::withoutGlobalScopes()->where('jenis', 'bulanan')->orderByDesc('id')->value('id');
        $extra = (int) BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $id)->where('di_luar_rab', true)->value('id');
        $this->as($akuntan, $s['c'])->put(route('web.ledger.budget-plans.assign', $id), ['akun' => [['id' => $extra, 'account_id' => $s['akun']]]])->assertSessionHas('success');
        $this->as($akuntan, $s['c'])->post(route('web.ledger.budget-requests.approve', $id))->assertSessionHas('success');
        $this->as($this->owner, $s['c'])->post(route('web.ledger.budget-requests.approve', $id))->assertSessionHas('success');

        return $id;
    }

    /** Isi sheet1.xml dari respons unduhan. */
    private function sheet($response): string
    {
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($path) === true, 'Berkas bukan zip/xlsx yang valid');
        $xml = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertNotFalse($zip->getFromName('xl/workbook.xml'));
        $zip->close();
        $this->assertNotSame('', $xml);

        return $xml;
    }

    public function test_excel_rab_tahunan_berisi_item_total_dan_dicatat_di_audit(): void
    {
        $s = $this->siap();

        $r = $this->as($this->owner, $s['c'])->get(route('web.ledger.budget-requests.excel', $s['plan']))->assertOk();
        $this->assertStringContainsString(self::XLSX, (string) $r->headers->get('Content-Type'));
        $cd = (string) $r->headers->get('Content-Disposition');
        $this->assertStringContainsString('attachment', $cd);
        $this->assertStringContainsString('RAB-Tahunan-', $cd);
        $this->assertStringContainsString('.xlsx', $cd);

        $xml = $this->sheet($r);
        foreach (['PT ', 'Hardware', 'Maintenance', 'Laptop', 'Servis AC', 'Brand: Acer', 'RAM 16GB', 'Shopee', 'Web Development', 'DISETUJUI FINAL', 'Subtotal A', 'Subtotal B', 'Cadangan tak terduga (10%)'] as $teks) {
            $this->assertStringContainsString($teks, $xml, "Excel tidak memuat: {$teks}");
        }
        // angka disimpan sebagai angka (bukan teks): subtotal, total, cadangan, total + cadangan
        foreach (['20000000', '500000', '20500000', '2050000', '22550000'] as $n) {
            $this->assertStringContainsString("<v>{$n}</v>", $xml, "Angka {$n} tidak ada");
        }

        $this->assertSame(1, DB::table('audit_logs')->where('entity_type', 'budget_request')->where('entity_id', $s['plan'])->where('aksi', 'print')->count());
    }

    public function test_excel_rab_bulanan_menandai_di_luar_rab(): void
    {
        $s = $this->siap();
        $id = $this->bulananFinal($s);

        $r = $this->as($this->owner, $s['c'])->get(route('web.ledger.budget-requests.excel', $id))->assertOk();
        $this->assertStringContainsString('RAB-Bulanan-', (string) $r->headers->get('Content-Disposition'));

        $xml = $this->sheet($r);
        foreach (['RAB BULANAN', 'Laptop', 'Kabel HDMI', 'DI LUAR RAB', 'Maret', 'Di antaranya DI LUAR RAB'] as $teks) {
            $this->assertStringContainsString($teks, $xml, "Excel tidak memuat: {$teks}");
        }
        $this->assertStringContainsString('<v>369000</v>', $xml); // 3 x 123.000
        $this->assertStringContainsString('<v>22000000</v>', $xml); // 2 x 11.000.000
    }

    public function test_excel_butuh_hak_print_dan_tidak_lintas_perusahaan(): void
    {
        $s = $this->siap();
        $url = route('web.ledger.budget-requests.excel', $s['plan']);

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get($url)->assertRedirect(route('web.login'));
        $this->as($this->anggota($s['c'], 'Kasir'), $s['c'])->get($url)->assertForbidden();
        $this->as($s['admin'], $s['c'])->get($url)->assertOk();

        $lain = User::factory()->create()->fresh();
        $this->as($lain, $this->company($lain))->get($url)->assertNotFound();
    }

    public function test_halaman_rab_menampilkan_tombol_excel_bagi_yang_berhak(): void
    {
        $s = $this->siap();

        // Gagal di sini = titik sambung di resources/views/pages/budget-requests/show.blade.php belum dipasang.
        $this->as($this->owner, $s['c'])->get(route('web.ledger.budget-requests.show', $s['plan']))->assertOk()
            ->assertSee('Unduh Excel')->assertSee(route('web.ledger.budget-requests.excel', $s['plan']), false);
    }
}
