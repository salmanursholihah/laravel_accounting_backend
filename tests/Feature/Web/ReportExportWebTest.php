<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Company;
use App\Models\User;
use App\Services\Accounting\Periods\PeriodService;
use App\Services\Platform\Actions\CreateCompany;
use App\Support\Web\Reports\ReportTableParser;
use App\Support\Web\SourceDocumentLink;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * Batch 4: ekspor PDF/Excel laporan dan tautan jurnal ke dokumen sumber.
 * Skenario sama dengan ReportBatchAWebTest: Maret 2026 modal 5.000.000, penjualan 1.000.000, beban 300.000. Memerlukan MySQL asli.
 * Jalankan: php artisan test --filter=ReportExportWebTest
 */
class ReportExportWebTest extends TestCase
{
    use PanelTestHelpers;
    use RefreshDatabase;

    private Company $co;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        $this->co = app(CreateCompany::class)->handle($this->owner, ['nama' => 'PT Ekspor ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang']);

        $this->jurnal('2026-03-01', '1-1110', '3-1000', '5000000');
        $this->jurnal('2026-03-10', '1-1110', '4-1000', '1000000');
        $this->jurnal('2026-03-12', '6-2000', '1-1110', '300000');
    }

    private function jurnal(string $tgl, string $d, string $k, string $nominal): void
    {
        $id = fn(string $kode) => (int) $this->in($this->co, fn() => Account::query()->where('kode', $kode)->value('id'));
        $this->as($this->owner, $this->co)->post(route('web.ledger.journals.store'), [
            'tanggal' => $tgl,
            'memo' => 'Uji',
            'lines' => [
                ['account_id' => $id($d), 'debit' => $nominal, 'kredit' => '', 'memo' => '', 'contact_id' => ''],
                ['account_id' => $id($k), 'debit' => '', 'kredit' => $nominal, 'memo' => '', 'contact_id' => ''],
            ],
        ])->assertSessionHasNoErrors();
    }

    private function url(string $slug, string $format, string $query = 'dari=2026-03-01&sampai=2026-03-31'): string
    {
        return "/panel/laporan/ekspor/{$slug}/{$format}?{$query}";
    }

    // ------------------------------------------------------------------ parser murni

    public function test_parser_mengubah_teks_rupiah_menjadi_angka(): void
    {
        $this->assertSame(5700000.0, ReportTableParser::number('Rp 5.700.000')['v']);
        $this->assertSame(-1250.0, ReportTableParser::number('-Rp 1.250')['v']);
        $this->assertSame(2, ReportTableParser::number('1.234,56')['dec']);
        $this->assertNull(ReportTableParser::number('1-1110'));
        $this->assertNull(ReportTableParser::number('Total'));
    }

    // ------------------------------------------------------------------ akses

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->app['auth']->guard('web')->forgetUser();
        $this->flushSession();

        $this->get($this->url('neraca-saldo', 'pdf'))->assertRedirect(route('web.login'));
    }

    public function test_format_selain_pdf_dan_xlsx_ditolak(): void
    {
        $this->as($this->owner, $this->co)->get($this->url('neraca', 'docx'))->assertNotFound();
        $this->as($this->owner, $this->co)->get($this->url('tidak-ada', 'pdf'))->assertNotFound();
    }

    // ------------------------------------------------------------------ ekspor

    private function periode(string $tgl = '2026-03-15'): int
    {
        return (int) $this->in($this->co, fn() => app(PeriodService::class)->periodFor($tgl)->id);
    }

    public function test_laporan_keuangan_bisa_diekspor_ke_pdf_dan_excel(): void
    {
        $p = $this->periode();
        $query = [
            'neraca' => "period_id={$p}",
            'laba-rugi' => "dari_period_id={$p}",
            'neraca-saldo' => "period_id={$p}",
            'buku-besar' => 'dari=2026-03-01&sampai=2026-03-31',
            'arus-kas' => 'dari=2026-03-01&sampai=2026-03-31',
        ];
        foreach ($query as $slug => $q) {
            $pdf = $this->as($this->owner, $this->co)->get($this->url($slug, 'pdf', $q));
            $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $pdf->getContent(), "PDF {$slug}");

            $xlsx = $this->as($this->owner, $this->co)->get($this->url($slug, 'xlsx', $q));
            $xlsx->assertOk();
            $this->assertStringStartsWith('PK', $xlsx->getContent(), "XLSX {$slug}");
        }
    }

    public function test_umur_piutang_diekspor_bila_ada_data_dan_ditolak_jelas_bila_kosong(): void
    {
        $this->as($this->owner, $this->co)->get($this->url('umur-utang', 'xlsx', 'per_tanggal=2026-05-01'))->assertStatus(422);

        $contact = $this->insert('contacts', ['kode' => 'K-AR', 'nama' => 'Pelanggan Aging', 'is_pelanggan' => true, 'is_pemasok' => false]);
        $this->insert('sales_invoices', [
            'public_id' => (string) Str::ulid(),
            'nomor' => 'INV-AR-1',
            'tanggal' => '2026-03-05',
            'jatuh_tempo' => '2026-04-05',
            'status' => 'posted',
            'contact_id' => $contact,
            'total' => '1000000',
            'sisa_tagihan' => '1000000',
        ]);

        $res = $this->as($this->owner, $this->co)->get($this->url('umur-piutang', 'pdf', 'per_tanggal=2026-05-01'));
        $res->assertOk();
        $this->assertStringStartsWith('%PDF', $res->getContent());
    }

    public function test_excel_neraca_saldo_berisi_angka_asli_bukan_teks(): void
    {

        $this->withoutExceptionHandling();
        $res = $this->as($this->owner, $this->co)->get($this->url('neraca-saldo', 'xlsx', 'period_id=' . $this->periode()))->assertOk();

        $file = tempnam(sys_get_temp_dir(), 'tes') . '.xlsx';
        file_put_contents($file, $res->getContent());
        try {
            $rows = IOFactory::load($file)->getActiveSheet()->toArray(null, true, false, false);
        } finally {
            @unlink($file);
        }

        $angka = [];
        foreach ($rows as $row) {
            foreach ($row as $v) {
                if (is_int($v) || is_float($v)) {
                    $angka[] = (float) $v;
                }
            }
        }
        $this->assertContains(5000000.0, $angka, 'Modal disetor 5.000.000 harus tersimpan sebagai angka.');
        $this->assertContains(5700000.0, $angka, 'Saldo kas 5.700.000 harus tersimpan sebagai angka.');
    }

    public function test_halaman_laporan_memuat_tombol_ekspor_dengan_filter_terbawa(): void
    {
        $this->as($this->owner, $this->co)->get('/panel/laporan/buku-besar?dari=2026-03-01&sampai=2026-03-31')
            ->assertOk()
            ->assertSee('/panel/laporan/ekspor/buku-besar/pdf', false)
            ->assertSee('/panel/laporan/ekspor/buku-besar/xlsx', false)
            ->assertSee('dari=2026-03-01', false);
    }

    // ------------------------------------------------------------------ dokumen sumber

    public function test_tautan_dokumen_sumber_untuk_faktur_dan_sumber_non_dokumen(): void
    {
        $this->as($this->owner, $this->co);
        $contact = $this->insert('contacts', ['kode' => 'K-1', 'nama' => 'Pelanggan Uji', 'is_pelanggan' => true, 'is_pemasok' => false]);
        $inv = $this->insert('sales_invoices', [
            'public_id' => (string) Str::ulid(),
            'nomor' => 'INV-EKS-1',
            'tanggal' => '2026-03-05',
            'jatuh_tempo' => '2026-04-05',
            'status' => 'posted',
            'contact_id' => $contact,
            'total' => '1000',
            'sisa_tagihan' => '1000',
        ]);

        $membership = \App\Models\CompanyUser::withoutGlobalScopes()
            ->where('company_id', $this->co->getKey())
            ->where('user_id', $this->owner->getKey())
            ->first();

        $this->in($this->co, function () use ($inv, $membership) {
            app(\App\Services\Platform\Tenancy\CurrentCompany::class)->set($this->co, $membership);
            $link = SourceDocumentLink::resolve('sales_invoice', $inv, $this->owner);
            $this->assertSame('Faktur Penjualan INV-EKS-1', $link['label']);
            $this->assertSame(route('web.trade.sales_invoice.show', $inv), $link['url']);

            $hilang = SourceDocumentLink::resolve('sales_invoice', 99999999, $this->owner);
            $this->assertSame('Faktur Penjualan', $hilang['label']);
            $this->assertNull($hilang['url']);

            $this->assertSame('Proses penyusutan aset', SourceDocumentLink::resolve('depreciation_run', 1, $this->owner)['label']);
            $this->assertNull(SourceDocumentLink::resolve('manual', null, $this->owner));
            $this->assertNull(SourceDocumentLink::resolve('jenis_ngawur', 1, $this->owner));
        });
    }

    private function insert(string $table, array $data): int
    {
        $data['company_id'] = $this->co->id;
        foreach (['created_at', 'updated_at'] as $col) {
            if (! array_key_exists($col, $data) && Schema::hasColumn($table, $col)) {
                $data[$col] = now();
            }
        }

        return (int) DB::table($table)->insertGetId($data);
    }
}
