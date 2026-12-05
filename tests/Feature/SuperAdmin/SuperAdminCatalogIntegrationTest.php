<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Services\Ai\AiConfigService;
use App\Services\Platform\Integrations\PlatformIntegrations;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Feature\Web\Concerns\PanelTestHelpers;

/** SA-3 Menu 7 (Katalog Toko Aplikasi) dan Menu 8 (Integrasi platform). */
class SuperAdminCatalogIntegrationTest extends SuperAdminTestCase
{
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->fresh();
    }

    public function test_menu_baru_menolak_tamu_dan_pengguna_tenant(): void
    {
        foreach (['/platform/katalog-aplikasi', '/platform/integrasi', '/platform/komunikasi', '/platform/komunikasi/email'] as $u) {
            $this->get($u)->assertRedirect(route('sa.login'));
        }
        foreach (['/platform/katalog-aplikasi', '/platform/integrasi', '/platform/komunikasi', '/platform/komunikasi/email'] as $u) {
            $this->actingAs($this->owner, 'web')->get($u)->assertForbidden();
        }
        $this->actingAs($this->owner, 'web')->put(route('sa.integrations.update', 'ai'), ['model' => 'x', 'status' => 'nonaktif', 'alasan' => 'coba saja'])->assertForbidden();
        $this->actingAs($this->owner, 'web')->put(route('sa.catalog.update', 'analisa_ai'), ['nama' => 'x', 'status' => 'tersedia', 'alasan' => 'coba saja'])->assertForbidden();
    }

    public function test_katalog_bawaan_terisi_dan_perubahan_tampil_di_toko_aplikasi_tenant(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->assertSame(7, DB::table('marketplace_apps')->count());

        $payload = ['nama' => 'Analisa AI Plus', 'deskripsi' => 'Deskripsi baru', 'harga' => '150000', 'status' => 'tersedia', 'urutan' => 7, 'is_active' => 1];
        $this->asAdmin($a)->put(route('sa.catalog.update', 'analisa_ai'), $payload)->assertSessionHasErrors('alasan');
        $this->asAdmin($a)->put(route('sa.catalog.update', 'analisa_ai'), $payload + ['alasan' => 'Penyesuaian harga'])->assertSessionHas('success');
        $this->as($this->owner, $c)->get(route('web.settings.app-store'))->assertOk()->assertSee('Analisa AI Plus')->assertSee('Rp 150.000');
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'catalog.update', 'target_label' => 'analisa_ai', 'alasan' => 'Penyesuaian harga']);

        // status segera dan sembunyikan
        $this->asAdmin($a)->put(route('sa.catalog.update', 'check_in'), ['nama' => 'Check In', 'status' => 'segera', 'urutan' => 4, 'is_active' => 1, 'alasan' => 'Belum dirilis'])->assertSessionHas('success');
        $this->asAdmin($a)->put(route('sa.catalog.update', 'e_faktur_ctas'), ['nama' => 'e-Faktur Coretax', 'status' => 'tersedia', 'urutan' => 6, 'alasan' => 'Disembunyikan sementara'])->assertSessionHas('success');
        $this->as($this->owner, $c)->get(route('web.settings.app-store'))->assertOk()->assertSee('Segera')->assertSee('Catat kunjungan petugas lapangan')->assertDontSee('Siapkan berkas XML faktur pajak keluaran');
    }

    public function test_katalog_kosong_jatuh_ke_config_dan_halaman_admin_hanya_jumlah_pemasang(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        DB::table('marketplace_apps')->delete();
        $this->as($this->owner, $c)->get(route('web.settings.app-store'))->assertOk()->assertSee('SmartLink e-Payment')->assertSee('Analisa AI');

        $ai = collect(config('apps_catalog'))->firstWhere('kode', 'analisa_ai');
        DB::table('marketplace_apps')->insert($ai + ['harga' => null, 'status' => 'tersedia', 'urutan' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ai_configs')->insert(['company_id' => $c->id, 'model' => 'm', 'status' => 'aktif', 'kirim_nama' => 0, 'api_key_terenkripsi' => 'RAHASIA-TENANT', 'created_at' => now(), 'updated_at' => now()]);
        $this->asAdmin($a)->get(route('sa.catalog.index'))->assertOk()->assertSee('1 perusahaan')->assertSee($c->nama)->assertDontSee('RAHASIA-TENANT');
    }

    public function test_log_audit_append_only(): void
    {
        [$a] = $this->duaAdmin();
        $log = PlatformAuditLog::record($a, 'catalog.update', 'marketplace_app', 1, 'x', 'uji');
        try {
            $log->update(['alasan' => 'diubah']);
            $this->fail('Update log harus ditolak.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }
        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_rahasia_integrasi_terenkripsi_tersamar_dan_tidak_masuk_audit(): void
    {
        [$a] = $this->duaAdmin();
        $kunci = 'sk-ant-RAHASIA-1234567890';
        $base = ['model' => 'claude-sonnet-5-5', 'status' => 'aktif', 'rahasia' => ['api_key' => $kunci]];

        $this->asAdmin($a)->put(route('sa.integrations.update', 'ai'), $base)->assertSessionHasErrors('alasan');
        $this->asAdmin($a)->put(route('sa.integrations.update', 'ai'), $base + ['alasan' => 'Pasang kunci bawaan'])->assertSessionHas('success');

        $raw = (string) DB::table('platform_integration_settings')->where('kunci', 'ai')->value('nilai_terenkripsi');
        $this->assertStringNotContainsString($kunci, $raw);
        $this->assertSame($kunci, app(PlatformIntegrations::class)->secrets('ai')['api_key']);

        $this->asAdmin($a)->get(route('sa.integrations.index'))->assertOk()->assertDontSee($kunci)->assertSee('7890');
        $log = PlatformAuditLog::query()->where('aksi', 'integration.update')->latest('id')->first();
        $this->assertStringNotContainsString($kunci, json_encode($log->detail_json) . $log->alasan);
        $this->assertSame(['api_key'], $log->detail_json['rahasia_diubah']);

        // isian kosong = nilai lama tetap; centang hapus = dikosongkan
        $this->asAdmin($a)->put(route('sa.integrations.update', 'ai'), ['model' => 'claude-sonnet-5-5', 'status' => 'aktif', 'rahasia' => ['api_key' => ''], 'alasan' => 'Ganti model'])->assertSessionHas('success');
        $this->assertSame($kunci, app(PlatformIntegrations::class)->secrets('ai')['api_key']);
        $this->asAdmin($a)->put(route('sa.integrations.update', 'ai'), ['model' => 'claude-sonnet-5-5', 'status' => 'aktif', 'hapus' => ['api_key'], 'alasan' => 'Cabut kunci'])->assertSessionHasErrors('form');
        $this->asAdmin($a)->put(route('sa.integrations.update', 'ai'), ['model' => 'claude-sonnet-5-5', 'status' => 'nonaktif', 'hapus' => ['api_key'], 'alasan' => 'Cabut kunci'])->assertSessionHas('success');
        $this->assertSame([], app(PlatformIntegrations::class)->secrets('ai'));
    }

    public function test_kunci_ai_bawaan_jadi_cadangan_tanpa_bocor_ke_tenant(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        DB::table('ai_configs')->insert(['company_id' => $c->id, 'model' => 'claude-sonnet-5-5', 'status' => 'aktif', 'kirim_nama' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $ai = app(AiConfigService::class);
        $this->assertNull($ai->key($c->id));

        $this->asAdmin($a)->put(route('sa.integrations.update', 'ai'), ['model' => 'claude-sonnet-5-5', 'status' => 'aktif', 'rahasia' => ['api_key' => 'sk-bawaan-9999'], 'alasan' => 'Kunci bawaan'])->assertSessionHas('success');
        $this->assertSame('sk-bawaan-9999', $ai->key($c->id));
        $this->assertNull($ai->ownKey($c->id));
        $tampil = $this->in($c, fn () => app(AiConfigService::class)->show());
        $this->assertNull($tampil['api_key'], 'kunci bawaan platform tidak boleh ditampilkan ke tenant');

        DB::table('ai_configs')->where('company_id', $c->id)->update(['api_key_terenkripsi' => \Illuminate\Support\Facades\Crypt::encryptString('sk-milik-sendiri')]);
        $this->assertSame('sk-milik-sendiri', $ai->key($c->id));
    }

    public function test_smtp_platform_diterapkan_hanya_bila_aktif(): void
    {
        [$a] = $this->duaAdmin();
        $pi = app(PlatformIntegrations::class);
        config(['mail.from.address' => 'asli@env.test']);
        $pi->applyMail();
        $this->assertSame('asli@env.test', config('mail.from.address'));

        $this->asAdmin($a)->put(route('sa.integrations.update', 'smtp'), ['host' => '', 'port' => 587, 'encryption' => 'tls', 'status' => 'aktif', 'alasan' => 'Coba aktifkan'])->assertSessionHasErrors('form');
        $this->asAdmin($a)->put(route('sa.integrations.update', 'smtp'), [
            'host' => 'smtp.platform.test', 'port' => 2525, 'username' => 'u', 'encryption' => 'tls', 'from_address' => 'noreply@platform.test', 'from_name' => 'Kasira',
            'status' => 'aktif', 'rahasia' => ['password' => 'sandi-smtp-rahasia'], 'alasan' => 'Pasang SMTP',
        ])->assertSessionHas('success');
        $pi->applyMail();
        $this->assertSame('smtp.platform.test', config('mail.mailers.smtp.host'));
        $this->assertSame(2525, config('mail.mailers.smtp.port'));
        $this->assertSame('sandi-smtp-rahasia', config('mail.mailers.smtp.password'));
        $this->assertSame('noreply@platform.test', config('mail.from.address'));
        $this->assertStringNotContainsString('sandi-smtp-rahasia', json_encode(PlatformAuditLog::query()->where('aksi', 'integration.update')->pluck('detail_json')));
    }

    public function test_pantauan_webhook_hanya_jumlah_tanpa_payload(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $row = fn (string $ext, string $st, ?string $at = null) => [
            'company_id' => $c->id, 'provider' => 'midtrans', 'external_id' => $ext, 'status_event' => 'settlement', 'payload' => json_encode(['gross_amount' => 'PAYLOAD-RAHASIA-999', 'order_id' => $ext]),
            'signature_valid' => 1, 'status_proses' => $st, 'percobaan' => 0, 'diterima_pada' => $at ?? now(),
        ];
        DB::table('webhook_events')->insert([$row('EXT-A', 'failed'), $row('EXT-B', 'failed'), $row('EXT-C', 'received', now()->subHour()->toDateTimeString()), $row('EXT-D', 'done')]);

        $r = $this->asAdmin($a)->get(route('sa.integrations.index'))->assertOk();
        $r->assertSee('midtrans')->assertDontSee('PAYLOAD-RAHASIA-999')->assertDontSee('EXT-A')->assertSee($c->nama);
        $sum = app(\App\Services\SuperAdmin\WebhookMonitor::class)->summary();
        $p = $sum['providers']->firstWhere('provider', 'midtrans');
        $this->assertSame([4, 2, 1, 1], [(int) $p->total, (int) $p->gagal, (int) $p->tertunda, (int) $p->macet]);
        $this->assertArrayNotHasKey('payload', (array) $p);
    }
}
