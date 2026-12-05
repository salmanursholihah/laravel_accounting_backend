<?php

namespace Tests\Feature\SuperAdmin;

use App\Mail\PlatformBulkMail;
use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Services\Platform\Comms\EmailTemplateService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Web\Concerns\PanelTestHelpers;

/** SA-3 Menu 11: pengumuman, pemeliharaan terjadwal, email massal ke Owner, templat email sistem. */
class SuperAdminCommsTest extends SuperAdminTestCase
{
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'sync']);
        $this->owner = User::factory()->create(['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->fresh();
    }

    private function ann(array $o = []): array
    {
        return $o + ['jenis' => 'pengumuman', 'judul' => 'Judul Uji', 'isi' => 'Isi pengumuman uji', 'tingkat' => 'info', 'tampil_mulai' => now()->subHour()->format('Y-m-d H:i:s'), 'alasan' => 'Pengumuman rutin'];
    }

    public function test_pengumuman_tampil_sebagai_banner_di_panel_dan_mengikuti_status_serta_jadwal(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();

        $this->asAdmin($a)->post(route('sa.comms.announcements.store'), $this->ann(['alasan' => '']))->assertSessionHasErrors('alasan');
        $this->asAdmin($a)->post(route('sa.comms.announcements.store'), $this->ann())->assertSessionHas('success');
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'announcement.create', 'target_label' => 'Judul Uji', 'alasan' => 'Pengumuman rutin']);
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertOk()->assertSee('Judul Uji')->assertSee('Isi pengumuman uji');

        // dinonaktifkan, belum waktunya, dan kedaluwarsa tidak tampil
        $id = (int) DB::table('platform_announcements')->value('id');
        $this->asAdmin($a)->post(route('sa.comms.announcements.toggle', $id), ['aktif' => 0, 'alasan' => 'Sudah tidak relevan'])->assertSessionHas('success');
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertDontSee('Judul Uji');
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'announcement.deactivate', 'target_id' => $id]);

        $this->asAdmin($a)->post(route('sa.comms.announcements.toggle', $id), ['aktif' => 1, 'alasan' => 'Aktifkan lagi'])->assertSessionHas('success');
        DB::table('platform_announcements')->where('id', $id)->update(['tampil_mulai' => now()->addDay()]);
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertDontSee('Judul Uji');
        DB::table('platform_announcements')->where('id', $id)->update(['tampil_mulai' => now()->subDays(2), 'tampil_sampai' => now()->subDay()]);
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertDontSee('Judul Uji');
    }

    public function test_pemeliharaan_wajib_jadwal_dan_banner_menampilkan_jendela(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $this->asAdmin($a)->post(route('sa.comms.announcements.store'), $this->ann(['jenis' => 'pemeliharaan', 'judul' => 'Pemeliharaan Server']))->assertSessionHasErrors('form');
        $this->asAdmin($a)->post(route('sa.comms.announcements.store'), $this->ann(['jenis' => 'pemeliharaan', 'judul' => 'Pemeliharaan Server', 'tingkat' => 'peringatan', 'jadwal_mulai' => '2026-12-20 22:00:00', 'jadwal_selesai' => '2026-12-20 23:30:00']))->assertSessionHas('success');
        $this->as($this->owner, $c)->get(route('web.dashboard'))->assertSee('Pemeliharaan Server')->assertSee('20/12/2026 22:00')->assertSee('23:30');
        $this->asAdmin($a)->post(route('sa.comms.announcements.store'), $this->ann(['jenis' => 'pemeliharaan', 'jadwal_mulai' => '2026-12-20 22:00:00', 'jadwal_selesai' => '2026-12-20 21:00:00']))->assertSessionHasErrors('form');
    }

    public function test_dashboard_platform_menghitung_pengumuman_aktif(): void
    {
        [$a] = $this->duaAdmin();
        $this->asAdmin($a)->post(route('sa.comms.announcements.store'), $this->ann())->assertSessionHas('success');
        $this->asAdmin($a)->get(route('sa.dashboard'))->assertOk()->assertDontSee('menunggu SA-3');
        $this->assertSame(1, app(\App\Services\SuperAdmin\DashboardMetrics::class)->summary()['pengumuman_aktif']);
    }

    public function test_email_massal_hanya_ke_owner_aktif_sekali_kirim_dan_audit_tanpa_alamat(): void
    {
        Mail::fake();
        [$a] = $this->duaAdmin();
        $c1 = $this->company();
        $o2 = User::factory()->create(['email' => 'owner2@contoh.test'])->fresh();
        $c2 = $this->company($o2);
        $o3 = User::factory()->create(['email' => 'owner3@contoh.test'])->fresh();
        $c3 = $this->company($o3);
        DB::table('companies')->where('id', $c3->id)->update(['status' => 'suspended']);
        $o4 = User::factory()->create(['email' => 'owner4@contoh.test'])->fresh();
        $this->company($o4);
        DB::table('users')->where('id', $o4->id)->update(['status' => 'suspended']);

        $this->asAdmin($a)->post(route('sa.comms.email.store'), ['subjek' => 'Info <b>penting</b>', 'isi' => 'Halo <script>x</script>', 'alasan' => ''])->assertSessionHasErrors('alasan');
        $this->asAdmin($a)->post(route('sa.comms.email.store'), ['subjek' => 'Info penting', 'isi' => 'Halo <script>x</script>', 'alasan' => 'Informasi fitur'])->assertSessionHas('success');
        $id = (int) DB::table('platform_bulk_emails')->value('id');
        $this->asAdmin($a)->post(route('sa.comms.email.send', $id), [])->assertSessionHasErrors('alasan');
        Mail::assertNothingSent();

        $this->asAdmin($a)->post(route('sa.comms.email.send', $id), ['alasan' => 'Kirim informasi fitur'])->assertSessionHas('success');
        Mail::assertSent(PlatformBulkMail::class, 2);
        Mail::assertSent(PlatformBulkMail::class, fn ($m) => $m->hasTo('owner@contoh.test') && str_contains($m->render(), '&lt;script&gt;x&lt;/script&gt;') && ! str_contains($m->render(), '<script>'));
        Mail::assertSent(PlatformBulkMail::class, fn ($m) => $m->hasTo('owner2@contoh.test'));
        Mail::assertNotSent(PlatformBulkMail::class, fn ($m) => $m->hasTo('owner3@contoh.test') || $m->hasTo('owner4@contoh.test'));
        $row = DB::table('platform_bulk_emails')->find($id);
        $this->assertSame(['terkirim', 2, 2, 0], [$row->status, $row->jumlah_target, $row->jumlah_terkirim, $row->jumlah_gagal]);

        // hanya sekali kirim
        $this->asAdmin($a)->post(route('sa.comms.email.send', $id), ['alasan' => 'Coba kirim ulang'])->assertSessionHasErrors('form');
        Mail::assertSent(PlatformBulkMail::class, 2);

        $log = PlatformAuditLog::query()->where('aksi', 'bulkmail.send')->first();
        $this->assertSame(2, $log->detail_json['jumlah_penerima']);
        $this->assertStringNotContainsString('@', json_encode($log->detail_json));
        $this->asAdmin($a)->get(route('sa.comms.email'))->assertOk()->assertDontSee('owner@contoh.test')->assertSee('Info penting');
    }

    public function test_templat_email_dapat_diedit_dan_dipakai_pengiriman(): void
    {
        Mail::fake();
        [$a] = $this->duaAdmin();
        $this->company();
        $tpl = app(EmailTemplateService::class);

        $this->asAdmin($a)->put(route('sa.comms.templates.update', 'email_massal'), ['subjek' => '[Kasira] {subjek}', 'isi' => 'Tanpa isi', 'is_active' => 1, 'alasan' => 'Ubah templat'])->assertSessionHasErrors('form');
        $this->asAdmin($a)->put(route('sa.comms.templates.update', 'email_massal'), ['subjek' => '[Kasira] {subjek}', 'isi' => "Yth. {nama_pemilik}\n{isi}", 'is_active' => 1, 'alasan' => ''])->assertSessionHasErrors('alasan');
        $this->asAdmin($a)->put(route('sa.comms.templates.update', 'email_massal'), ['subjek' => '[Kasira] {subjek}', 'isi' => "Yth. {nama_pemilik}\n{isi}", 'is_active' => 1, 'alasan' => 'Ubah templat'])->assertSessionHas('success');
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'emailtemplate.update', 'target_label' => 'email_massal']);
        $this->assertSame('[Kasira] Halo', $tpl->render('email_massal', ['subjek' => 'Halo', 'isi' => 'z', 'nama_pemilik' => 'Budi'])['subjek']);

        $this->asAdmin($a)->post(route('sa.comms.email.store'), ['subjek' => 'Rilis', 'isi' => 'Fitur baru', 'alasan' => 'Rilis fitur'])->assertSessionHas('success');
        $this->asAdmin($a)->post(route('sa.comms.email.send', (int) DB::table('platform_bulk_emails')->value('id')), ['alasan' => 'Kirim rilis'])->assertSessionHas('success');
        Mail::assertSent(PlatformBulkMail::class, fn ($m) => $m->subjekEmail === '[Kasira] Rilis' && str_contains($m->isiEmail, 'Fitur baru') && str_starts_with($m->isiEmail, 'Yth. '));

        // templat nonaktif / dihapus: cadangan ke config
        DB::table('platform_email_templates')->delete();
        $this->assertSame('Halo', $tpl->render('email_massal', ['subjek' => 'Halo', 'isi' => 'z', 'nama_pemilik' => 'Budi'])['subjek']);
    }
}
