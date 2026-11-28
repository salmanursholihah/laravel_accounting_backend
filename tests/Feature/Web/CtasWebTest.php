<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/** e-Faktur Coretax (/panel/pajak/e-faktur-coretax): pemeriksaan, NITKU, dan ekspor XML. Memerlukan MySQL asli. Jalankan: php artisan test --filter=CtasWebTest */
class CtasWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    private const NPWP = '1234567890123456';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function perusahaan(): object
    {
        $c = $this->company();
        DB::table('companies')->where('id', $c->id)->update(['npwp' => self::NPWP]);

        return $c;
    }

    private function pelanggan($c, ?string $npwp, string $nama = 'CV Sinar Jaya'): int
    {
        return (int) DB::table('contacts')->insertGetId([
            'company_id' => $c->id, 'kode' => 'C-' . Str::random(6), 'nama' => $nama, 'alamat' => 'Jl. Malioboro 1', 'email' => 'sinar@example.com',
            'npwp' => $npwp, 'is_pelanggan' => 1, 'is_aktif' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ppn12($c): int
    {
        return (int) DB::table('tax_codes')->insertGetId([
            'company_id' => $c->id, 'kode' => 'PPN-T' . Str::random(4), 'nama' => 'PPN 12% DPP 11/12', 'jenis' => 'ppn', 'tarif' => '0.120000',
            'dpp_pembilang' => 11, 'dpp_penyebut' => 12, 'berlaku_dari' => '2025-01-01', 'is_aktif' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function faktur($c, int $kontak, string $nomor = 'SI-0001', string $status = 'posted', string $ppn = '110000', bool $denganBaris = true): int
    {
        $id = (int) DB::table('sales_invoices')->insertGetId([
            'public_id' => (string) Str::ulid(), 'company_id' => $c->id, 'nomor' => $nomor, 'tanggal' => '2026-02-01', 'status' => $status, 'contact_id' => $kontak,
            'dpp' => '1000000', 'total_pajak' => $ppn, 'total' => '1110000', 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($denganBaris) {
            DB::table('sales_invoices_lines')->insert([
                'company_id' => $c->id, 'sales_invoice_id' => $id, 'line_no' => 1, 'item_id' => null, 'deskripsi' => 'Jasa instalasi IPAL', 'qty' => '1', 'harga' => '1000000',
                'diskon_persen' => '0', 'tax_code_id' => $this->ppn12($c), 'jumlah' => '1000000',
            ]);
        }

        return $id;
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/pajak/e-faktur-coretax')->assertRedirect(route('web.login'));
    }

    public function test_daftar_menandai_faktur_siap_dan_belum_lengkap(): void
    {
        $c = $this->perusahaan();
        $this->faktur($c, $this->pelanggan($c, '9876543210987654', 'CV Lengkap'), 'SI-OK');
        $this->faktur($c, $this->pelanggan($c, null, 'CV Tanpa NPWP'), 'SI-KOSONG');

        $this->as($this->owner, $c)->get(route('web.tax.ctas.index'))->assertOk()
            ->assertSee('SI-OK')->assertSee('Siap')->assertSee('SI-KOSONG')->assertSee('Belum lengkap')->assertSee('NPWP pelanggan kosong');
    }

    public function test_draft_tanpa_ppn_dan_perusahaan_lain_tidak_tampil(): void
    {
        $c = $this->perusahaan();
        $k = $this->pelanggan($c, '9876543210987654');
        $this->faktur($c, $k, 'SI-DRAFT', 'draft');
        $this->faktur($c, $k, 'SI-NOPPN', 'posted', '0');
        $lain = User::factory()->create()->fresh();
        $b = $this->company($lain);
        $this->faktur($b, $this->pelanggan($b, '9876543210987654'), 'SI-LAIN');

        $this->as($this->owner, $c)->get(route('web.tax.ctas.index'))->assertOk()
            ->assertDontSee('SI-DRAFT')->assertDontSee('SI-NOPPN')->assertDontSee('SI-LAIN');
    }

    public function test_ekspor_xml_berisi_data_faktur(): void
    {
        $c = $this->perusahaan();
        $id = $this->faktur($c, $this->pelanggan($c, '9876543210987654', 'CV Lengkap'));

        $res = $this->as($this->owner, $c)->post(route('web.tax.ctas.export'), ['ids' => [$id]]);

        $res->assertOk();
        $this->assertStringContainsString('xml', (string) $res->headers->get('Content-Type'));
        $xml = $res->getContent();
        foreach ([
            '<TaxInvoiceBulk', '<TIN>' . self::NPWP . '</TIN>', '<TaxInvoiceDate>2026-02-01</TaxInvoiceDate>', '<TrxCode>04</TrxCode>',
            '<RefDesc>SI-0001</RefDesc>', '<SellerIDTKU>' . self::NPWP . '000000</SellerIDTKU>', '<BuyerTin>9876543210987654</BuyerTin>',
            '<BuyerIDTKU>9876543210987654000000</BuyerIDTKU>', '<BuyerName>CV Lengkap</BuyerName>', '<Name>Jasa instalasi IPAL</Name>', '<Opt>B</Opt>',
            '<TaxBase>1000000</TaxBase>', '<OtherTaxBase>916667</OtherTaxBase>', '<VATRate>12</VATRate>', '<VAT>110000</VAT>',
        ] as $potongan) {
            $this->assertStringContainsString($potongan, $xml);
        }
        $this->assertNotFalse(simplexml_load_string($xml), 'XML harus valid');
    }

    public function test_ekspor_faktur_belum_lengkap_ditolak_seluruhnya(): void
    {
        $c = $this->perusahaan();
        $ok = $this->faktur($c, $this->pelanggan($c, '9876543210987654'), 'SI-OK');
        $buruk = $this->faktur($c, $this->pelanggan($c, null), 'SI-BURUK');

        $this->as($this->owner, $c)->post(route('web.tax.ctas.export'), ['ids' => [$ok, $buruk]])
            ->assertRedirect(route('web.tax.ctas.index'))->assertSessionHas('error');
    }

    public function test_ekspor_tanpa_pilihan_atau_faktur_perusahaan_lain_ditolak(): void
    {
        $c = $this->perusahaan();
        $lain = User::factory()->create()->fresh();
        $b = $this->company($lain);
        DB::table('companies')->where('id', $b->id)->update(['npwp' => self::NPWP]);
        $idLain = $this->faktur($b, $this->pelanggan($b, '9876543210987654'), 'SI-LAIN');

        $this->as($this->owner, $c)->post(route('web.tax.ctas.export'), [])->assertSessionHasErrors('ids');
        $this->as($this->owner, $c)->post(route('web.tax.ctas.export'), ['ids' => [$idLain]])->assertRedirect(route('web.tax.ctas.index'))->assertSessionHas('error');
    }

    public function test_nitku_disimpan_dipakai_di_xml_dan_divalidasi(): void
    {
        $c = $this->perusahaan();
        $id = $this->faktur($c, $this->pelanggan($c, '9876543210987654'));

        $this->as($this->owner, $c)->put(route('web.tax.ctas.settings'), ['nitku' => '1234567890123456000001'])->assertRedirect(route('web.tax.ctas.index'))->assertSessionHas('success');
        $this->assertDatabaseHas('ctas_settings', ['company_id' => $c->id, 'nitku' => '1234567890123456000001']);
        $this->as($this->owner, $c)->post(route('web.tax.ctas.export'), ['ids' => [$id]])->assertOk();
        $this->assertStringContainsString('<SellerIDTKU>1234567890123456000001</SellerIDTKU>', $this->as($this->owner, $c)->post(route('web.tax.ctas.export'), ['ids' => [$id]])->getContent());

        $this->as($this->owner, $c)->put(route('web.tax.ctas.settings'), ['nitku' => '12345'])->assertSessionHasErrors('nitku');
    }

    public function test_admin_boleh_ekspor_tetapi_tidak_boleh_mengubah_pengaturan_dan_kasir_ditolak(): void
    {
        $c = $this->perusahaan();
        $id = $this->faktur($c, $this->pelanggan($c, '9876543210987654'));
        $admin = $this->anggota($c, 'Admin');
        $kasir = $this->anggota($c, 'Kasir');

        $this->as($admin, $c)->post(route('web.tax.ctas.export'), ['ids' => [$id]])->assertOk();
        $this->as($admin, $c)->put(route('web.tax.ctas.settings'), ['nitku' => '1234567890123456000001'])->assertForbidden();
        $this->as($kasir, $c)->get(route('web.tax.ctas.index'))->assertForbidden();
    }

    public function test_menu_menampilkan_e_faktur_coretax(): void
    {
        $c = $this->perusahaan();
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertSee('e-Faktur Coretax');
    }
}
