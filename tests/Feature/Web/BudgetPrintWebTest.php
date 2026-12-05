<?php

namespace Tests\Feature\Web;

use App\Models\BudgetRequest;
use App\Models\BudgetRequestItem;
use App\Models\Company;
use App\Models\Division;
use App\Models\PrintTemplate;
use App\Models\User;
use App\Services\Ledger\Budgets\BudgetRequestPrinter;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * B30 tahap 4: cetak PDF RAB Tahunan dan RAB Bulanan (format Excel RAB, penanda DI LUAR RAB, tanda tangan Disusun/Diperiksa/Disetujui, Desain Cetakan).
 * Butuh MySQL. Jalankan: php artisan test --filter=BudgetPrintWebTest
 */
class BudgetPrintWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    /** @return array{c:Company,div:int,admin:User,akun:int,plan:int,laptop:int,servis:int} RAB Tahunan 2027 final (tanpa Akuntan, jadi Owner yang melengkapi kode akun dan menyetujui). */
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

    private function payload(array $s, array $over = []): array
    {
        return array_merge(['division_id' => $s['div'], 'tahun' => 2027, 'bulan' => 3, 'aksi' => 'simpan', 'plan' => [
            $s['laptop'] => ['pilih' => '1', 'volume' => '2', 'harga_satuan' => '11000000'], // 22 juta, lebih besar dari RAB 20 juta
        ], 'items' => [
            ['kategori' => 'Lain-lain', 'uraian' => 'Kabel HDMI', 'volume' => '3', 'satuan' => 'Pcs', 'harga_satuan' => '123000'], // 369.000, di luar RAB
        ]], $over);
    }

    private function terakhir(): int
    {
        return (int) BudgetRequest::withoutGlobalScopes()->where('jenis', 'bulanan')->orderByDesc('id')->value('id');
    }

    private function setuju(array $s, User $u, int $id)
    {
        return $this->as($u, $s['c'])->post(route('web.ledger.budget-requests.approve', $id));
    }

    /** RAB Bulanan (Laptop dari RAB Tahunan + Kabel HDMI di luar RAB) yang disetujui Akuntan lalu Owner. @return array{0:int,1:User} */
    private function bulananFinal(array $s): array
    {
        $akuntan = $this->anggota($s['c'], 'Akuntan');
        $this->as($s['admin'], $s['c'])->post(route('web.ledger.budget-monthly.store'), $this->payload($s, ['aksi' => 'ajukan']))->assertSessionHasNoErrors();
        $id = $this->terakhir();
        $extra = (int) BudgetRequestItem::withoutGlobalScopes()->where('budget_request_id', $id)->where('di_luar_rab', true)->value('id');
        $this->as($akuntan, $s['c'])->put(route('web.ledger.budget-plans.assign', $id), ['akun' => [['id' => $extra, 'account_id' => $s['akun']]]])->assertSessionHas('success');
        $this->setuju($s, $akuntan, $id)->assertSessionHas('success');
        $this->setuju($s, $this->owner, $id)->assertSessionHas('success');
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'disetujui']);

        return [$id, $akuntan];
    }

    private function dataCetak(Company $c, int $id): array
    {
        return $this->in($c, fn () => app(BudgetRequestPrinter::class)->data(BudgetRequest::query()->findOrFail($id), $this->owner));
    }

    private function html(Company $c, array $d): string
    {
        return $this->in($c, fn () => view('pages.budget-requests.print', $d)->render());
    }

    private function eq(string $expected, ?string $actual): void
    {
        $this->assertNotNull($actual);
        $this->assertSame(0, bccomp($expected, $actual, 4), "diharapkan {$expected}, dapat {$actual}");
    }

    public function test_cetak_pdf_rab_tahunan_inline_unduh_dan_dicatat_di_audit(): void
    {
        $s = $this->siap();
        $nomor = (string) BudgetRequest::withoutGlobalScopes()->where('id', $s['plan'])->value('nomor');

        $r = $this->as($this->owner, $s['c'])->get(route('web.ledger.budget-requests.print', $s['plan']))->assertOk();
        $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('inline; filename="RAB-Tahunan-', $r->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $r->getContent());
        $this->assertNotSame('', $nomor);

        $r2 = $this->as($this->owner, $s['c'])->get(route('web.ledger.budget-requests.print', [$s['plan'], 'unduh' => 1]))->assertOk();
        $this->assertStringContainsString('attachment;', $r2->headers->get('Content-Disposition'));
        $this->assertSame(2, DB::table('audit_logs')->where('entity_type', 'budget_request')->where('entity_id', $s['plan'])->where('aksi', 'print')->count());

        $this->as($this->owner, $s['c'])->get(route('web.ledger.budget-requests.show', $s['plan']))->assertOk()->assertSee('Cetak PDF');
    }

    public function test_data_cetak_rab_tahunan_mengikuti_format_excel(): void
    {
        $s = $this->siap();
        $d = $this->dataCetak($s['c'], $s['plan']);

        $this->assertSame('tahunan', $d['jenis']);
        $this->assertSame('landscape', $d['orientasi']);
        $this->assertFalse($d['pivot']);
        $this->assertCount(2, $d['dokumen']['groups']);
        $this->assertSame(['A', 'B'], array_column($d['dokumen']['groups'], 'huruf'));
        $this->eq('20000000', $d['dokumen']['groups'][0]['subtotal']);
        $this->eq('500000', $d['dokumen']['groups'][1]['subtotal']);
        $this->eq('20500000', $d['dokumen']['total']);
        $this->eq('2050000', $d['dokumen']['cadangan']);
        $this->eq('22550000', $d['dokumen']['grand']);
        $this->eq('0', $d['dokumen']['luar_total']);
        $laptop = $d['dokumen']['groups'][0]['items'][0];
        $this->assertTrue($laptop['online']);
        $this->assertSame('6-100', $laptop['kode']);
        $this->assertSame(['Brand: Acer', '- RAM 16GB'], $laptop['spek']);
        $this->assertSame('WEB - Web Development', $d['dokumen']['divisi']);

        $this->assertSame(['Disusun oleh', 'Diperiksa oleh', 'Disetujui oleh'], array_column($d['tanda_tangan'], 'label'));
        $this->assertSame($s['admin']->name, $d['tanda_tangan'][0]['nama']);
        $this->assertNull($d['tanda_tangan'][1]['nama']); // tidak ada Akuntan: dikosongkan untuk tanda tangan basah
        $this->assertSame($this->owner->name, $d['tanda_tangan'][2]['nama']);
        $this->assertStringContainsString('DISETUJUI FINAL', $d['banner']['teks']);

        $html = $this->html($s['c'], $d);
        foreach (['RENCANA ANGGARAN BIAYA', 'PERIODE 1 TAHUN 2027', 'A. Hardware', 'Subtotal A. Hardware', 'B. Maintenance', 'Laptop *', '- Brand: Acer', '- RAM 16GB', 'Shopee',
            'TOTAL ANGGARAN (sebelum cadangan)', 'Cadangan tak terduga (10%)', 'TOTAL ANGGARAN KESELURUHAN', '22.550.000', 'Diperiksa oleh', 'Disetujui oleh', 'DISETUJUI FINAL', 'Web Development'] as $t) {
            $this->assertStringContainsString($t, $html, "tidak ditemukan: {$t}");
        }
        $this->assertStringNotContainsString('- - RAM', $html);
        $this->assertStringNotContainsString('DI LUAR RAB', $html);
    }

    public function test_cetak_rab_bulanan_menandai_di_luar_rab_dan_item_melebihi_rab(): void
    {
        $s = $this->siap();
        [$id, $akuntan] = $this->bulananFinal($s);
        $plan = BudgetRequest::withoutGlobalScopes()->find($s['plan']);

        $r = $this->as($this->owner, $s['c'])->get(route('web.ledger.budget-requests.print', $id))->assertOk();
        $this->assertSame('application/pdf', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('RAB-Bulanan-', $r->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $r->getContent());

        $d = $this->dataCetak($s['c'], $id);
        $this->assertSame('bulanan', $d['jenis']);
        $this->eq('22369000', $d['dokumen']['total']);
        $this->eq('369000', $d['dokumen']['luar_total']);
        $this->assertSame($plan->nomor, $d['dokumen']['acuan']);
        $luar = collect($d['dokumen']['groups'])->flatMap(fn ($g) => $g['items'])->firstWhere('uraian', 'Kabel HDMI');
        $this->assertTrue($luar['luar']);
        $this->assertTrue($d['dokumen']['banding']['ada_lebih']);
        $this->assertStringContainsString('diterapkan ke Anggaran', $d['banner']['teks']);
        $this->assertSame($akuntan->name, $d['tanda_tangan'][1]['nama']);
        $this->assertSame($this->owner->name, $d['tanda_tangan'][2]['nama']);

        $html = $this->html($s['c'], $d);
        foreach (['RAB BULANAN - PERIODE MARET 2027', 'DI LUAR RAB', 'Kabel HDMI', 'TOTAL RAB BULANAN', 'termasuk dalam total di atas', 'Perbandingan dengan RAB Tahunan', 'LEBIH BESAR DARI RAB', 'Acuan RAB Tahunan', (string) $plan->nomor, '22.369.000'] as $t) {
            $this->assertStringContainsString($t, $html, "tidak ditemukan: {$t}");
        }
        $this->assertStringNotContainsString('Bulan Rencana', $html); // kolom khusus RAB Tahunan
        $this->assertStringNotContainsString('Cadangan tak terduga', $html);
    }

    public function test_tanda_tangan_owner_yang_mengajukan_sendiri_baru_terisi_setelah_final(): void
    {
        $s = $this->siap();
        $akuntan = $this->anggota($s['c'], 'Akuntan');
        $this->as($this->owner, $s['c'])->post(route('web.ledger.budget-monthly.store'), $this->payload($s, ['plan' => [$s['laptop'] => ['pilih' => '1']], 'items' => [], 'aksi' => 'ajukan']))->assertSessionHasNoErrors();
        $id = $this->terakhir();

        $d = $this->dataCetak($s['c'], $id);
        $this->assertStringContainsString('MENUNGGU PERSETUJUAN', $d['banner']['teks']);
        $this->assertNull($d['tanda_tangan'][2]['nama']);
        $this->assertSame('Belum diputuskan', $d['tanda_tangan'][2]['catatan']);

        $this->setuju($s, $akuntan, $id)->assertSessionHas('success'); // Owner mengajukan: tahap Owner dilewati, RAB langsung final
        $this->assertDatabaseHas('budget_requests', ['id' => $id, 'status' => 'disetujui']);
        $d = $this->dataCetak($s['c'], $id);
        $this->assertSame($akuntan->name, $d['tanda_tangan'][1]['nama']);
        $this->assertSame($this->owner->name, $d['tanda_tangan'][2]['nama']);
    }

    public function test_cetak_rab_draft_diberi_pita_draft(): void
    {
        $c = $this->company();
        $div = (int) $this->in($c, fn () => Division::create(['kode' => 'HR', 'nama' => 'Human Resource', 'is_aktif' => true]))->id;
        $this->as($this->owner, $c)->post(route('web.ledger.budget-plans.store'), [
            'division_id' => $div, 'tahun' => 2027, 'cadangan_persen' => '0', 'aksi' => 'simpan',
            'items' => [['kategori' => 'Hardware', 'uraian' => 'Printer', 'volume' => '1', 'satuan' => 'Unit', 'harga_satuan' => '2000000']],
        ])->assertSessionHasNoErrors();
        $id = (int) BudgetRequest::withoutGlobalScopes()->where('jenis', 'tahunan')->value('id');

        $d = $this->dataCetak($c, $id);
        $this->assertStringContainsString('DRAFT', $d['banner']['teks']);
        $this->assertNull($d['tanda_tangan'][2]['nama']);
        $html = $this->html($c, $d);
        $this->assertStringContainsString('(belum diajukan)', $html);
        $this->assertStringContainsString('Cadangan tak terduga (0%)', $html);
        $this->as($this->owner, $c)->get(route('web.ledger.budget-requests.print', $id))->assertOk();
    }

    public function test_cetak_mengikuti_desain_cetakan_untuk_rab_tahunan(): void
    {
        $s = $this->siap();
        $this->in($s['c'], fn () => PrintTemplate::create([
            'doc_type' => 'budget_request', 'nama' => 'RAB Resmi', 'ukuran_kertas' => 'A4', 'orientasi' => 'portrait', 'is_default' => true, 'is_aktif' => true,
            'layout_json' => ['header' => ['teks' => 'Dokumen internal rahasia', 'tampil_alamat' => false], 'footer' => ['teks' => 'Simpan 5 tahun', 'tanda_tangan' => ['Pemohon', 'Kepala Keuangan', 'Direktur']]],
        ]));

        $d = $this->dataCetak($s['c'], $s['plan']);
        $this->assertSame('portrait', $d['orientasi']);
        $this->assertSame(['Pemohon', 'Kepala Keuangan', 'Direktur'], array_column($d['tanda_tangan'], 'label'));
        $html = $this->html($s['c'], $d);
        foreach (['Dokumen internal rahasia', 'Simpan 5 tahun', 'Kepala Keuangan', 'A. Hardware'] as $t) {
            $this->assertStringContainsString($t, $html);
        }
        $r = $this->as($this->owner, $s['c'])->get(route('web.ledger.budget-requests.print', $s['plan']))->assertOk();
        $this->assertStringStartsWith('%PDF', $r->getContent());
    }

    public function test_cetak_rab_baru_butuh_hak_print_dan_tidak_lintas_perusahaan(): void
    {
        $s = $this->siap();
        $url = route('web.ledger.budget-requests.print', $s['plan']);

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get($url)->assertRedirect(route('web.login'));
        $this->as($this->anggota($s['c'], 'Kasir'), $s['c'])->get($url)->assertForbidden();
        $this->as($s['admin'], $s['c'])->get($url)->assertOk();

        $lain = User::factory()->create()->fresh();
        $this->as($lain, $this->company($lain))->get($url)->assertNotFound();
    }
}
