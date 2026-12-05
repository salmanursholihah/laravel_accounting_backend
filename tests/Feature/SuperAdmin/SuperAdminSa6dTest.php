<?php

namespace Tests\Feature\SuperAdmin;

use App\Mail\PlatformBulkMail;
use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Services\Platform\Comms\EmailTemplateService;
use App\Services\Platform\Maintenance\MaintenanceService;
use App\Services\SuperAdmin\SubscriptionReminderService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Web\Concerns\PanelTestHelpers;

/** SA-6d: versi aplikasi, uji SMTP, templat pengingat, pengingat langganan, ekspor CSV audit, pemeliharaan otomatis. */
class SuperAdminSa6dTest extends SuperAdminTestCase
{
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->fresh();
        config(['platform_ops.reminders.email' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function langganan(object $c, string $status, int $sisaHari): int
    {
        DB::table('company_subscriptions')->where('company_id', $c->id)->update(['is_current' => false]);

        return (int) DB::table('company_subscriptions')->insertGetId([
            'company_id' => $c->id, 'plan_id' => DB::table('platform_plans')->value('id'), 'status' => $status, 'mulai_pada' => now()->subDays(30)->toDateString(),
            'berakhir_pada' => now()->addDays($sisaHari)->toDateString(), 'is_current' => true, 'jenis' => 'tetapkan', 'created_at' => now(),
        ]);
    }

    public function test_menu_baru_ditolak_untuk_tamu_dan_pengguna_tenant(): void
    {
        $this->post('/platform/integrasi-smtp/uji')->assertRedirect(route('sa.login'));
        $this->get('/platform/audit/ekspor')->assertRedirect(route('sa.login'));
        $this->actingAs($this->owner, 'web')->get('/platform/audit/ekspor')->assertForbidden();
        $this->actingAs($this->owner, 'web')->post('/platform/integrasi-smtp/uji', ['tujuan' => 'a@b.test', 'alasan' => 'coba saja'])->assertForbidden();
    }

    public function test_kesehatan_menampilkan_versi_tanpa_rahasia(): void
    {
        [$a] = $this->duaAdmin();
        config(['platform_ops.app_version' => '1.4.2']);
        $this->asAdmin($a)->get(route('sa.health.index'))->assertOk()->assertSee('Versi &amp; lingkungan', false)->assertSee('1.4.2')->assertSee(PHP_VERSION)->assertSee(app()->version())
            ->assertDontSee((string) config('app.key'));
    }

    public function test_uji_smtp_terkirim_tercatat_tanpa_alamat_dan_wajib_alasan(): void
    {
        Mail::fake();
        [$a] = $this->duaAdmin();
        $this->asAdmin($a)->post(route('sa.integrations.smtp-test'), ['tujuan' => 'tujuan.rahasia@contoh.test'])->assertSessionHasErrors('alasan');
        Mail::assertNothingSent();

        $this->asAdmin($a)->post(route('sa.integrations.smtp-test'), ['tujuan' => 'tujuan.rahasia@contoh.test', 'alasan' => 'cek pengaturan'])->assertSessionHas('success');
        Mail::assertSent(PlatformBulkMail::class, fn ($m) => $m->hasTo('tujuan.rahasia@contoh.test'));
        $log = PlatformAuditLog::query()->where('aksi', 'integration.smtp_test')->firstOrFail();
        $this->assertStringNotContainsString('tujuan.rahasia', json_encode($log->getAttributes()));
        $this->assertSame('terkirim', $log->detail_json['hasil']);
    }

    public function test_uji_smtp_gagal_menampilkan_galat_singkat_dan_tercatat(): void
    {
        [$a] = $this->duaAdmin();
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Connection refused'));
        $this->asAdmin($a)->post(route('sa.integrations.smtp-test'), ['tujuan' => 'x@contoh.test', 'alasan' => 'cek pengaturan'])->assertSessionHasErrors('form');
        $this->assertSame('gagal', PlatformAuditLog::query()->where('aksi', 'integration.smtp_test')->firstOrFail()->detail_json['hasil']);
    }

    public function test_templat_pengingat_tersedia_dan_dirender(): void
    {
        foreach (['pengingat_trial', 'pengingat_langganan', 'langganan_berakhir'] as $k) {
            $this->assertDatabaseHas('platform_email_templates', ['kode' => $k, 'is_active' => true]);
        }
        $r = app(EmailTemplateService::class)->render('pengingat_langganan', ['nama_pemilik' => 'Budi', 'nama_perusahaan' => 'PT Uji', 'nama_paket' => 'Pro', 'berakhir_pada' => '10/12/2026', 'sisa_hari' => 3]);
        $this->assertStringContainsString('3 hari', $r['subjek']);
        $this->assertStringContainsString('Budi', $r['isi']);
        $this->assertStringNotContainsString('{', $r['isi']);
    }

    public function test_pengingat_langganan_dikirim_sekali_ke_owner_dan_sesuai_jenis(): void
    {
        Mail::fake();
        $c = $this->company();
        $this->langganan($c, 'active', 3);
        $s = app(SubscriptionReminderService::class);

        $this->assertSame(1, $s->run()['dikirim']);
        Mail::assertSent(PlatformBulkMail::class, fn ($m) => $m->hasTo('owner@contoh.test') && str_contains($m->subjekEmail, 'Langganan') && str_contains($m->subjekEmail, '3 hari'));
        $this->assertSame(0, $s->run()['dikirim']); // tidak diulang

        $c2 = $this->company(User::factory()->create(['email' => 'owner2@contoh.test'])->fresh());
        $this->langganan($c2, 'trial', 7);
        $s->run();
        Mail::assertSent(PlatformBulkMail::class, fn ($m) => str_contains($m->subjekEmail, 'Trial paket'));
    }

    public function test_pengingat_tidak_dikirim_di_luar_jadwal_dan_pemberitahuan_berakhir_sekali(): void
    {
        Mail::fake();
        $c = $this->company();
        $this->langganan($c, 'active', 10);
        $s = app(SubscriptionReminderService::class);
        $this->assertSame(0, $s->run()['dikirim']);

        DB::table('company_subscriptions')->where('company_id', $c->id)->where('is_current', true)->update(['berakhir_pada' => now()->subDay()->toDateString()]);
        $this->assertSame(1, $s->run()['dikirim']);
        Mail::assertSent(PlatformBulkMail::class, fn ($m) => str_contains($m->subjekEmail, 'telah berakhir'));
        $this->assertSame(0, $s->run()['dikirim']);

        DB::table('company_subscriptions')->where('company_id', $c->id)->where('is_current', true)->update(['berakhir_pada' => now()->subDays(30)->toDateString()]);
        DB::table('platform_state')->where('kunci', 'like', 'rem:%')->delete();
        $this->assertSame(0, $s->run()['dikirim']); // sudah lama berakhir: tidak membanjiri
    }

    public function test_pengingat_bisa_dimatikan(): void
    {
        Mail::fake();
        config(['platform_ops.reminders.email' => false]);
        $c = $this->company();
        $this->langganan($c, 'active', 1);
        $this->assertSame(0, app(SubscriptionReminderService::class)->run()['dikirim']);
        Mail::assertNothingSent();
    }

    public function test_pemeliharaan_berakhir_otomatis_hanya_bila_dipilih(): void
    {
        [$a] = $this->duaAdmin();
        $m = app(MaintenanceService::class);
        $m->enable($a, 'Upgrade', now()->addHour()->toDateTimeString(), 'jadwal rutin', true);
        $this->assertFalse($m->expireIfDue()); // belum lewat
        Carbon::setTestNow(now()->addHours(2));
        $this->assertTrue($m->expireIfDue());
        $this->assertFalse($m->state(true)['aktif']);
        $log = PlatformAuditLog::query()->where('aksi', 'maintenance.disable')->latest('id')->firstOrFail();
        $this->assertNull($log->actor_id);
        $this->assertStringContainsString('otomatis', (string) $log->alasan);
        Carbon::setTestNow();

        $m->enable($a, 'Upgrade 2', now()->addHour()->toDateTimeString(), 'jadwal rutin', false);
        Carbon::setTestNow(now()->addHours(5));
        $this->assertFalse($m->expireIfDue()); // tanpa pilihan otomatis tetap aktif
        $this->assertTrue($m->state(true)['aktif']);
    }

    public function test_ekspor_csv_audit_dengan_filter_dan_perlindungan_rumus(): void
    {
        [$a] = $this->duaAdmin();
        PlatformAuditLog::record($a, 'company.suspend', 'company', 1, '=HYPERLINK("x")', 'alasan uji ekspor');
        $res = $this->asAdmin($a)->get(route('sa.audit.export'))->assertOk();
        $this->assertStringContainsString('text/csv', $res->headers->get('Content-Type'));
        $csv = $res->streamedContent();
        $this->assertStringContainsString('waktu,pelaku,aksi', $csv);
        $this->assertStringContainsString('company.suspend', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv); // sel rumus dinetralkan
        $this->assertTrue(PlatformAuditLog::query()->where('aksi', 'audit.export')->exists()); // ekspor tercatat

        $kosong = $this->asAdmin($a)->get(route('sa.audit.export', ['sampai' => '2000-01-01']))->streamedContent();
        $this->assertStringNotContainsString('company.suspend', $kosong);
        $lain = $this->asAdmin($a)->get(route('sa.audit.export', ['aksi' => 'tidak.ada']))->streamedContent();
        $this->assertStringNotContainsString('company.suspend', $lain);
    }

    public function test_halaman_audit_punya_filter_tanggal_dan_tombol_ekspor(): void
    {
        [$a] = $this->duaAdmin();
        $this->asAdmin($a)->get(route('sa.audit.index'))->assertOk()->assertSee('Ekspor CSV')->assertSee('name="dari"', false);
    }
}
