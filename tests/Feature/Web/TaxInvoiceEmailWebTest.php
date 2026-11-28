<?php

namespace Tests\Feature\Web;

use App\Mail\TaxInvoiceMail;
use App\Models\SalesInvoice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/** Panel Web Email Faktur Pajak (/panel/pajak/email-faktur). Memerlukan MySQL asli. Jalankan: php artisan test --filter=TaxInvoiceEmailWebTest */
class TaxInvoiceEmailWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function faktur($c, string $status = 'posted', string $ppn = '110000', string $nomor = 'SI-0001'): int
    {
        return (int) DB::table('sales_invoices')->insertGetId([
            'public_id' => (string) Str::ulid(), 'company_id' => $c->id, 'nomor' => $nomor, 'tanggal' => '2026-02-01', 'status' => $status,
            'dpp' => '1000000', 'total_pajak' => $ppn, 'total' => '1110000', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function kirim($c, int $faktur, ?string $email = 'budi@example.com')
    {
        return $this->as($this->owner, $c)->post(route('web.tax.invoice-emails.store'), [
            'sales_invoice_id' => $faktur, 'email_tujuan' => $email, 'tanggal' => '2026-02-02', 'pesan' => 'Terima kasih',
        ]);
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/pajak/email-faktur')->assertRedirect(route('web.login'));
    }

    public function test_kirim_email_dan_tercatat(): void
    {
        Mail::fake();
        $c = $this->company();
        $id = $this->faktur($c);

        $this->kirim($c, $id)->assertRedirect(route('web.tax.invoice-emails.index'))->assertSessionHas('success');

        Mail::assertSent(TaxInvoiceMail::class, fn ($m) => $m->hasTo('budi@example.com'));
        $this->assertDatabaseHas('tax_invoice_emails', ['company_id' => $c->id, 'sales_invoice_id' => $id, 'email_tujuan' => 'budi@example.com', 'status' => 'terkirim']);
        $this->as($this->owner, $c)->get(route('web.tax.invoice-emails.index'))->assertOk()->assertSee('SI-0001')->assertSee('budi@example.com')->assertSee('Terkirim');
    }

    public function test_faktur_draft_atau_tanpa_ppn_ditolak(): void
    {
        Mail::fake();
        $c = $this->company();

        $this->kirim($c, $this->faktur($c, 'draft', '110000', 'SI-D'))->assertSessionHasErrors('form');
        $this->kirim($c, $this->faktur($c, 'posted', '0', 'SI-N'))->assertSessionHasErrors('form');
        Mail::assertNothingSent();
        $this->assertDatabaseCount('tax_invoice_emails', 0);
    }

    public function test_tanpa_email_dan_tanpa_kontak_ditolak(): void
    {
        Mail::fake();
        $c = $this->company();

        $this->kirim($c, $this->faktur($c), null)->assertSessionHasErrors('form');
        Mail::assertNothingSent();
    }

    public function test_faktur_perusahaan_lain_tidak_ditemukan(): void
    {
        Mail::fake();
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);

        $this->kirim($a, $this->faktur($b, 'posted', '110000', 'SI-B'))->assertSessionHasErrors('form');
        Mail::assertNothingSent();
    }

    public function test_isi_email_memuat_nomor_dan_ppn(): void
    {
        $c = $this->company();
        $id = $this->faktur($c);

        $html = $this->in($c, fn () => (new TaxInvoiceMail(SalesInvoice::query()->findOrFail($id), 'PT Uji', 'Budi', 'Terima kasih')))->render();

        $this->assertStringContainsString('SI-0001', $html);
        $this->assertStringContainsString('110.000,00', $html);
        $this->assertStringContainsString('Budi', $html);
    }
}
