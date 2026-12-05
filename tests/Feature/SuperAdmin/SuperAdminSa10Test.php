<?php

namespace Tests\Feature\SuperAdmin;

use App\Mail\PlatformBulkMail;
use App\Models\User;
use App\Services\Platform\Branding\PlatformBranding;
use App\Services\Platform\Comms\BulkRecipientLog;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Web\Concerns\PanelTestHelpers;

/** SA-10: halaman 503 dan email massal memakai Tampilan & logo; log pengiriman email massal per penerima. */
class SuperAdminSa10Test extends SuperAdminTestCase
{
    use PanelTestHelpers;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'sync', 'mail.default' => 'array']);
        $this->owner = User::factory()->create(['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->fresh();
    }

    private function brand(array $o = []): void
    {
        DB::table('platform_branding')->updateOrInsert(['id' => 1], $o + [
            'app_nama' => 'Akuntansi Uji', 'warna_utama' => '#1D4ED8', 'warna_aksen' => '#FACC15', 'warna_rail' => '#0F172A',
            'logo_mime' => null, 'logo_data' => null, 'logo_versi' => 0, 'updated_at' => now(),
        ]);
    }

    private function logoRow(): array
    {
        return ['logo_mime' => 'image/png', 'logo_data' => self::PNG, 'logo_versi' => 3];
    }

    private function dua(): void
    {
        $this->company();
        $o2 = User::factory()->create(['email' => 'owner2@contoh.test'])->fresh();
        $this->company($o2);
    }

    private function kirim($a, string $isi = 'Halo semua'): int
    {
        $this->asAdmin($a)->post(route('sa.comms.email.store'), ['subjek' => 'Info', 'isi' => $isi, 'alasan' => 'Informasi fitur'])->assertSessionHas('success');
        $id = (int) DB::table('platform_bulk_emails')->max('id');
        $this->asAdmin($a)->post(route('sa.comms.email.send', $id), ['alasan' => 'Kirim informasi fitur'])->assertSessionHas('success');

        return $id;
    }

    public function test_halaman_503_memakai_nama_warna_dan_logo_platform(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->brand($this->logoRow());
        $this->asAdmin($a)->post(route('sa.health.maintenance.enable'), ['pesan' => 'Upgrade database', 'alasan' => 'Migrasi terjadwal'])->assertSessionHas('success');

        $r = $this->as($this->owner, $c)->get(route('web.dashboard'));
        $r->assertStatus(503)->assertSee('Upgrade database')->assertSee('Pemeliharaan - Akuntansi Uji')->assertSee('#1D4ED8', false)->assertSee('#FACC15', false);
        $r->assertSee('/platform/logo?v=3', false);
        $this->assertSame('300', $r->headers->get('Retry-After'));
        // alamat logo tetap terjangkau saat pemeliharaan (rute /platform dikecualikan)
        $this->get('/platform/logo')->assertOk();
    }

    public function test_halaman_503_tanpa_logo_memakai_nama_dan_tanpa_tabel_memakai_bawaan(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->brand(['app_nama' => 'Toko <b>X</b>']);
        $this->asAdmin($a)->post(route('sa.health.maintenance.enable'), ['pesan' => 'Perbaikan', 'alasan' => 'Perbaikan rutin'])->assertSessionHas('success');

        $r = $this->as($this->owner, $c)->get(route('web.dashboard'));
        $r->assertStatus(503)->assertSee('Toko &lt;b&gt;X&lt;/b&gt;', false)->assertDontSee('Toko <b>X</b>', false)->assertDontSee('<img class="logo"', false);

        DB::table('platform_branding')->delete();
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertStatus(503)->assertSee('Pemeliharaan - Kasira');
    }

    public function test_email_massal_memakai_nama_dan_warna_platform_dan_tetap_meng_escape_isi(): void
    {
        $this->brand();
        $html = (new PlatformBulkMail('Info', 'Halo <script>x</script>'))->render();
        $this->assertStringContainsString('Akuntansi Uji', $html);
        $this->assertStringContainsString('#0F172A', $html);
        $this->assertStringContainsString('#FACC15', $html);
        $this->assertStringContainsString('&lt;script&gt;x&lt;/script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    public function test_email_massal_menyematkan_logo_saat_dikirim_sungguhan(): void
    {
        $this->brand($this->logoRow());
        $b = PlatformBranding::get();
        Mail::to('owner@contoh.test')->send(new PlatformBulkMail('Info', 'Halo', $b, PlatformBranding::logo()));
        $raw = Mail::mailer('array')->getSymfonyTransport()->messages()->first()->toString();
        $this->assertStringContainsString('image/png', $raw);
        $this->assertStringContainsString('Content-Disposition: inline', $raw);
    }

    public function test_log_per_penerima_mencatat_status_tanpa_alamat_utuh_dan_tanpa_isi(): void
    {
        Mail::fake();
        [$a] = $this->duaAdmin();
        $this->dua();
        $id = $this->kirim($a, 'Rahasia isi pesan');

        $rows = DB::table('platform_bulk_email_recipients')->where('bulk_email_id', $id)->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame(['terkirim', 'terkirim'], $rows->pluck('status')->all());
        $this->assertEqualsCanonicalizing(['o***@contoh.test', 'o***@contoh.test'], $rows->pluck('email_tersamar')->all());
        $this->assertSame(2, $rows->pluck('email_hash')->unique()->count());
        $dump = json_encode($rows);
        $this->assertStringNotContainsString('owner@contoh.test', $dump);
        $this->assertStringNotContainsString('owner2@contoh.test', $dump);
        $this->assertStringNotContainsString('Rahasia isi pesan', $dump);

        $this->asAdmin($a)->get(route('sa.comms.email.recipients', $id))->assertOk()->assertSee('o***@contoh.test')->assertDontSee('owner@contoh.test')->assertDontSee('Rahasia isi pesan');
        $this->asAdmin($a)->get(route('sa.comms.email'))->assertOk()->assertSee('Rincian');
    }

    public function test_penerima_gagal_dicatat_dengan_kelas_galat_saja_dan_tidak_menghentikan_yang_lain(): void
    {
        [$a] = $this->duaAdmin();
        $this->dua();
        Event::listen(MessageSending::class, function (MessageSending $e) {
            foreach ($e->message->getTo() as $to) {
                if ($to->getAddress() === 'owner2@contoh.test') {
                    throw new \RuntimeException('smtp menolak owner2@contoh.test');
                }
            }
        });
        $id = $this->kirim($a);

        $m = DB::table('platform_bulk_emails')->find($id);
        $this->assertSame(['sebagian_gagal', 1, 1], [$m->status, $m->jumlah_terkirim, $m->jumlah_gagal]);
        $g = DB::table('platform_bulk_email_recipients')->where('bulk_email_id', $id)->where('status', 'gagal')->first();
        $this->assertSame('RuntimeException', $g->galat_kelas);
        $this->assertStringNotContainsString('smtp', json_encode($g));
        $this->assertSame(1, DB::table('platform_bulk_email_recipients')->where('bulk_email_id', $id)->where('status', 'terkirim')->count());

        $this->asAdmin($a)->get(route('sa.comms.email.recipients', [$id, 'status' => 'gagal']))->assertOk()->assertSee('RuntimeException')->assertDontSee('smtp');
    }

    public function test_pencatatan_log_yang_gagal_tidak_menggagalkan_pengiriman(): void
    {
        Mail::fake();
        [$a] = $this->duaAdmin();
        $this->dua();
        // jangan memakai DDL (drop table): MySQL commit implisit memutus transaksi RefreshDatabase dan menulari tes lain
        DB::beforeExecuting(function ($query) {
            if (str_contains($query, 'platform_bulk_email_recipients')) {
                throw new \RuntimeException('tabel log tidak tersedia');
            }
        });
        $id = $this->kirim($a);
        $m = DB::table('platform_bulk_emails')->find($id);
        $this->assertSame(['terkirim', 2, 0], [$m->status, $m->jumlah_terkirim, $m->jumlah_gagal]);
    }

    public function test_rincian_penerima_ditolak_untuk_tamu_dan_pengguna_tenant_dan_404_bila_tidak_ada(): void
    {
        [$a] = $this->duaAdmin();
        $this->get('/platform/komunikasi/email/1/penerima')->assertRedirect(route('sa.login'));
        $this->actingAs($this->owner, 'web')->get('/platform/komunikasi/email/1/penerima')->assertForbidden();
        $this->asAdmin($a)->get('/platform/komunikasi/email/999/penerima')->assertNotFound();
    }

    public function test_samar_dan_hash_alamat(): void
    {
        $this->assertSame('o***@contoh.test', BulkRecipientLog::mask('owner@contoh.test'));
        $this->assertSame('a***', BulkRecipientLog::mask('abc'));
        $this->assertSame(BulkRecipientLog::hash('Owner@Contoh.test '), BulkRecipientLog::hash('owner@contoh.test'));
        $this->assertSame(64, strlen(BulkRecipientLog::hash('x@y.test')));
    }
}
