<?php

namespace Tests\Feature\Web;

use App\Models\BudgetDeadline;
use App\Models\BudgetDeadlineOpening;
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

/** Rekap gabungan RAB Tahunan (B31 tahap 3). Butuh MySQL. Jalankan: php artisan test --filter=BudgetRecapWebTest */
class BudgetRecapWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function divisi(Company $c, string $kode): int
    {
        return (int) $this->in($c, fn () => Division::create(['kode' => $kode, 'nama' => "Divisi {$kode}", 'is_aktif' => true]))->id;
    }

    /** RAB Tahunan langsung lewat DB (tanpa alur persetujuan): Hardware 20.000.000 (Maret) + Maintenance 500.000 (tanpa bulan), cadangan 10%. */
    private function rab(Company $c, int $div, string $status, string $nomor, int $tahun = 2027): int
    {
        return (int) $this->in($c, function () use ($div, $status, $nomor, $tahun) {
            $r = BudgetRequest::create([
                'nomor' => $nomor, 'judul' => "RAB {$nomor}", 'tahun' => $tahun, 'status' => $status, 'jenis' => BudgetRequest::TAHUNAN,
                'division_id' => $div, 'cadangan_persen' => 10, 'total' => '22550000', 'ronde' => 1,
            ]);
            BudgetRequestItem::create(['budget_request_id' => $r->id, 'urut' => 1, 'kategori' => 'Hardware', 'uraian' => 'Laptop', 'volume' => 2, 'satuan' => 'Unit', 'harga_satuan' => '10000000', 'jumlah' => '20000000', 'bulan_rencana' => 3]);
            BudgetRequestItem::create(['budget_request_id' => $r->id, 'urut' => 2, 'kategori' => 'Maintenance', 'uraian' => 'Servis AC', 'volume' => 1, 'satuan' => 'Kali', 'harga_satuan' => '500000', 'jumlah' => '500000', 'bulan_rencana' => null]);

            return $r->id;
        });
    }

    public function test_tamu_diarahkan_ke_login_dan_kasir_ditolak(): void
    {
        $c = $this->company();
        $this->get(route('web.ledger.budget-recap.index'))->assertRedirect(route('web.login'));
        $this->get(route('web.ledger.budget-recap.pdf'))->assertRedirect(route('web.login'));

        $kasir = $this->anggota($c, 'Kasir');
        $this->as($kasir, $c)->get(route('web.ledger.budget-recap.index'))->assertForbidden();
        $this->as($kasir, $c)->get(route('web.ledger.budget-recap.excel'))->assertForbidden();
        $this->as($kasir, $c)->get(route('web.ledger.budget-recap.pdf'))->assertForbidden();
    }

    public function test_hanya_rab_final_yang_dihitung_dan_divisi_lain_masuk_daftar_belum_final(): void
    {
        $c = $this->company();
        $a = $this->divisi($c, 'AAA');
        $b = $this->divisi($c, 'BBB');
        $this->divisi($c, 'CCC');
        $this->rab($c, $a, BudgetRequest::DISETUJUI, 'RAB-A');
        $this->rab($c, $b, BudgetRequest::MENUNGGU, 'RAB-B');

        $r = $this->as($this->owner, $c)->get(route('web.ledger.budget-recap.index', ['tahun' => 2027]))->assertOk();
        $r->assertSee('Rp 20.500.000')->assertSee('Rp 2.050.000')->assertSee('Rp 22.550.000');
        $r->assertSee('Menunggu persetujuan')->assertSee('Belum ada RAB Tahunan');
        $r->assertSee('1 dari 3 divisi aktif sudah final');
        // RAB-B yang menunggu tidak ikut dihitung (kalau ikut, total gabungan menjadi Rp 45.100.000).
        $r->assertDontSee('Rp 45.100.000');
    }

    public function test_rab_yang_sudah_digantikan_revisi_tidak_dihitung_dua_kali(): void
    {
        $c = $this->company();
        $a = $this->divisi($c, 'AAA');
        $lama = $this->rab($c, $a, BudgetRequest::DISETUJUI, 'RAB-A0');
        $baru = $this->rab($c, $a, BudgetRequest::DISETUJUI, 'RAB-A1');
        DB::table('budget_requests')->where('id', $lama)->update(['digantikan_oleh_id' => $baru]);

        $this->as($this->owner, $c)->get(route('web.ledger.budget-recap.index', ['tahun' => 2027]))->assertOk()
            ->assertSee('RAB-A1')->assertDontSee('RAB-A0')->assertDontSee('Rp 45.100.000');
    }

    public function test_tahun_lain_tidak_tercampur(): void
    {
        $c = $this->company();
        $a = $this->divisi($c, 'AAA');
        $this->rab($c, $a, BudgetRequest::DISETUJUI, 'RAB-2026', 2026);

        $this->as($this->owner, $c)->get(route('web.ledger.budget-recap.index', ['tahun' => 2027]))->assertOk()
            ->assertSee('Belum ada RAB Tahunan final untuk tahun 2027')->assertDontSee('RAB-2026');
    }

    public function test_role_terkunci_divisi_hanya_melihat_divisinya_sendiri(): void
    {
        $c = $this->company();
        $a = $this->divisi($c, 'AAA');
        $b = $this->divisi($c, 'BBB');
        $this->rab($c, $a, BudgetRequest::DISETUJUI, 'RAB-A');
        $this->rab($c, $b, BudgetRequest::DISETUJUI, 'RAB-B');

        // Admin dikunci ke divisinya (seperti staf divisi): keluarkan Admin dari daftar lintas divisi hanya untuk tes ini.
        config(['rab.tahunan.lintas_divisi' => ['Owner', 'Akuntan']]);
        $staf = $this->anggota($c, 'Admin');
        DB::table('company_users')->where('company_id', $c->id)->where('user_id', $staf->id)->update(['division_id' => $a]);

        // Memaksa ?divisi=BBB tidak membuka divisi lain.
        $this->as($staf, $c)->get(route('web.ledger.budget-recap.index', ['tahun' => 2027, 'divisi' => $b]))->assertOk()
            ->assertSee('RAB-A')->assertDontSee('RAB-B')->assertDontSee('Divisi BBB');
    }

    public function test_akun_tanpa_divisi_tidak_melihat_data(): void
    {
        $c = $this->company();
        $a = $this->divisi($c, 'AAA');
        $this->rab($c, $a, BudgetRequest::DISETUJUI, 'RAB-A');

        config(['rab.tahunan.lintas_divisi' => ['Owner', 'Akuntan']]);
        $staf = $this->anggota($c, 'Admin');

        $this->as($staf, $c)->get(route('web.ledger.budget-recap.index', ['tahun' => 2027]))->assertOk()
            ->assertDontSee('RAB-A')->assertSee('belum tertaut ke divisi');
    }

    public function test_ekspor_excel_berisi_data_rekap(): void
    {
        $c = $this->company();
        $a = $this->divisi($c, 'AAA');
        $this->rab($c, $a, BudgetRequest::DISETUJUI, 'RAB-A');

        $res = $this->as($this->owner, $c)->get(route('web.ledger.budget-recap.excel', ['tahun' => 2027]))->assertOk();
        $this->assertStringContainsString('Rekap-RAB-2027.xlsx', (string) $res->headers->get('content-disposition'));

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($res->baseResponse->getFile()->getPathname()) === true);
        $sheet1 = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('Divisi AAA', $sheet1);
        $this->assertStringContainsString('<v>22550000</v>', $sheet1);
        $this->assertNotFalse($zip->getFromName('xl/workbook.xml'));
        $zip->close();
    }

    public function test_ekspor_pdf(): void
    {
        $c = $this->company();
        $a = $this->divisi($c, 'AAA');
        $this->rab($c, $a, BudgetRequest::DISETUJUI, 'RAB-A');

        $res = $this->as($this->owner, $c)->get(route('web.ledger.budget-recap.pdf', ['tahun' => 2027, 'unduh' => 1]))->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $res->headers->get('content-type'));
        $this->assertStringContainsString('attachment', (string) $res->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $res->getContent());
    }

    public function test_filter_tidak_valid_ditolak(): void
    {
        $c = $this->company();
        $this->as($this->owner, $c)->get(route('web.ledger.budget-recap.index', ['tahun' => 'abc']))->assertSessionHasErrors('tahun');
        $this->as($this->owner, $c)->get(route('web.ledger.budget-recap.index', ['divisi' => 99999]))->assertSessionHasErrors('divisi');
    }

    private function tutup(Company $c, int $hariLalu, int $tahun = 2027): void
    {
        $this->in($c, fn () => BudgetDeadline::create(['tahun' => $tahun, 'tutup_pada' => now()->subDays($hariLalu)->toDateString()]));
    }

    public function test_tanpa_deadline_tidak_ada_peringatan_terlambat(): void
    {
        $c = $this->company();
        $this->divisi($c, 'AAA');

        $this->as($this->owner, $c)->get(route('web.ledger.budget-recap.index', ['tahun' => 2027]))->assertOk()
            ->assertDontSee('Terlambat</span>', false)->assertDontSee('Penutupan usulan 2027');
    }

    public function test_deadline_lewat_menandai_divisi_yang_belum_mengajukan_saja(): void
    {
        $c = $this->company();
        $a = $this->divisi($c, 'AAA');
        $b = $this->divisi($c, 'BBB');
        $d = $this->divisi($c, 'DDD');
        $this->rab($c, $a, BudgetRequest::DISETUJUI, 'RAB-A');
        $this->rab($c, $b, BudgetRequest::DRAFT, 'RAB-B');
        $this->rab($c, $d, BudgetRequest::MENUNGGU, 'RAB-D');
        $this->tutup($c, 5);

        $r = $this->as($this->owner, $c)->get(route('web.ledger.budget-recap.index', ['tahun' => 2027]))->assertOk();
        $r->assertSee('Penutupan usulan 2027')->assertSee('sudah lewat');
        // Hanya BBB (draft, tidak diajukan) yang terlambat; DDD sudah diajukan sebelum tenggat dan tinggal menunggu persetujuan.
        $this->assertSame(1, substr_count($r->getContent(), 'Terlambat</span>'));
    }

    public function test_deadline_belum_lewat_tidak_menandai_terlambat(): void
    {
        $c = $this->company();
        $b = $this->divisi($c, 'BBB');
        $this->rab($c, $b, BudgetRequest::DRAFT, 'RAB-B');
        $this->tutup($c, -10); // tutup 10 hari lagi

        $this->as($this->owner, $c)->get(route('web.ledger.budget-recap.index', ['tahun' => 2027]))->assertOk()
            ->assertSee('masih berjalan')->assertDontSee('Terlambat</span>', false);
    }

    public function test_divisi_yang_dibuka_kembali_tidak_dianggap_terlambat(): void
    {
        $c = $this->company();
        $b = $this->divisi($c, 'BBB');
        $this->rab($c, $b, BudgetRequest::DRAFT, 'RAB-B');
        $this->tutup($c, 5);
        $this->in($c, fn () => BudgetDeadlineOpening::create(['division_id' => $b, 'tahun' => 2027, 'sampai' => now()->addDays(3)->toDateString(), 'alasan' => 'Uji', 'dibuka_oleh' => $this->owner->id]));

        $this->as($this->owner, $c)->get(route('web.ledger.budget-recap.index', ['tahun' => 2027]))->assertOk()
            ->assertSee('Dibuka kembali')->assertDontSee('Terlambat</span>', false);
    }
}
