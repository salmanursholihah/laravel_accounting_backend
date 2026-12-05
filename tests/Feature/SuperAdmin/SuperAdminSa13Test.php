<?php

namespace Tests\Feature\SuperAdmin;

use App\Mail\PlatformBulkMail;
use App\Models\User;
use App\Services\Platform\Access\CompanyUserService;
use App\Services\Platform\Comms\EmailTemplateService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\Web\Concerns\PanelTestHelpers;

/** SA-13 (bagian email): templat undangan dan reset sandi, pengiriman, dan halaman terima undangan. */
class SuperAdminSa13Test extends SuperAdminTestCase
{
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['email' => 'owner@contoh.test'])->fresh();
    }

    private function undang($c, string $email = 'baru@uji.test'): array
    {
        return $this->in($c, fn () => app(CompanyUserService::class)->invite($email, $this->roleId('Kasir'), $this->owner));
    }

    public function test_templat_tersedia_dan_variabel_terisi(): void
    {
        foreach (['undangan_pengguna', 'reset_sandi'] as $kode) {
            $this->assertDatabaseHas('platform_email_templates', ['kode' => $kode, 'is_active' => true]);
        }
        $r = app(EmailTemplateService::class)->render('undangan_pengguna', [
            'nama_perusahaan' => 'PT Maju', 'nama_pengundang' => 'Budi', 'nama_role' => 'Kasir', 'tautan_undangan' => 'https://x.test/u/abc', 'berlaku_sampai' => '01/01/2027 10:00',
        ]);
        $this->assertStringContainsString('PT Maju', $r['subjek']);
        $this->assertStringContainsString('https://x.test/u/abc', $r['isi']);
        $this->assertStringNotContainsString('{', $r['isi']);
    }

    public function test_undangan_mengirim_email_dengan_tautan_dan_nama_perusahaan(): void
    {
        Mail::fake();
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.settings.users.invite'), ['email' => 'Baru@Uji.Test', 'role_id' => $this->roleId('Kasir')])->assertSessionHas('success');
        $token = session('invite')['token'];

        $this->assertTrue(session('invite')['email_terkirim']);
        Mail::assertSent(PlatformBulkMail::class, fn (PlatformBulkMail $m) => $m->hasTo('baru@uji.test')
            && str_contains($m->isiEmail, route('web.invitation.show', ['token' => $token]))
            && str_contains($m->isiEmail, $c->nama)
            && str_contains($m->subjekEmail, $c->nama));
    }

    public function test_templat_yang_diedit_dipakai_dan_nonaktif_kembali_ke_bawaan(): void
    {
        Mail::fake();
        $c = $this->company();
        DB::table('platform_email_templates')->where('kode', 'undangan_pengguna')->update(['isi' => 'Ayo gabung: {tautan_undangan}', 'subjek' => 'Gabung {nama_perusahaan} sekarang']);
        $this->undang($c, 'satu@uji.test');
        Mail::assertSent(PlatformBulkMail::class, fn ($m) => $m->hasTo('satu@uji.test') && str_starts_with($m->isiEmail, 'Ayo gabung: ') && str_starts_with($m->subjekEmail, 'Gabung '));

        DB::table('platform_email_templates')->where('kode', 'undangan_pengguna')->update(['is_active' => false]);
        $this->undang($c, 'dua@uji.test');
        Mail::assertSent(PlatformBulkMail::class, fn ($m) => $m->hasTo('dua@uji.test') && str_contains($m->isiEmail, 'mengundang Anda bergabung'));
    }

    public function test_gagal_kirim_email_tidak_menggagalkan_undangan(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp mati'));
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.settings.users.invite'), ['email' => 'tahan@uji.test', 'role_id' => $this->roleId('Kasir')])
            ->assertRedirect(route('web.settings.users.index'))->assertSessionHas('success');
        $this->assertFalse(session('invite')['email_terkirim']);
        $this->assertDatabaseHas('user_invitations', ['company_id' => $c->id, 'email' => 'tahan@uji.test', 'status' => 'pending']);
    }

    public function test_email_reset_memakai_templat_dan_tautan_panel(): void
    {
        Notification::fake();
        $this->post(route('web.password.email'), ['email' => 'owner@contoh.test']);

        $n = Notification::sent($this->owner, ResetPassword::class)->first();
        $mail = $n->toMail($this->owner);
        $this->assertInstanceOf(PlatformBulkMail::class, $mail);
        $this->assertTrue($mail->hasTo('owner@contoh.test'));
        $this->assertStringContainsString('/panel/reset-sandi/', $mail->isiEmail);
        $this->assertStringContainsString('email=', $mail->isiEmail);
        $this->assertStringContainsString($this->owner->name, $mail->isiEmail);
        $this->assertStringNotContainsString('{', $mail->isiEmail);
        $this->assertStringContainsString('reset-sandi', $mail->render());
    }

    public function test_halaman_terima_undangan_butuh_login_dan_email_sama(): void
    {
        $c = $this->company();
        $inv = $this->undang($c);
        $url = route('web.invitation.show', ['token' => $inv['token']]);

        $this->get($url)->assertRedirect(route('web.login'));

        $lain = User::factory()->create(['email' => 'lain@uji.test'])->fresh();
        $this->actingAs($lain, 'web')->get($url)->assertOk()->assertSee('ditujukan untuk baru@uji.test')->assertDontSee('Terima undangan');
        $this->actingAs($lain, 'web')->post(route('web.invitation.accept', ['token' => $inv['token']]))->assertSessionHasErrors('form');
        $this->assertDatabaseHas('user_invitations', ['id' => $inv['id'], 'status' => 'pending']);
    }

    public function test_terima_undangan_menambah_anggota_dan_token_tak_bisa_dipakai_ulang(): void
    {
        $c = $this->company();
        $inv = $this->undang($c);
        $baru = User::factory()->create(['email' => 'baru@uji.test'])->fresh();
        $url = route('web.invitation.show', ['token' => $inv['token']]);

        $this->actingAs($baru, 'web')->get($url)->assertOk()->assertSee($c->nama)->assertSee('Kasir')->assertSee('Terima undangan');
        $this->actingAs($baru, 'web')->post(route('web.invitation.accept', ['token' => $inv['token']]))->assertRedirect(route('web.company.choose'))->assertSessionHas('success');

        $this->assertDatabaseHas('company_users', ['company_id' => $c->id, 'user_id' => $baru->id, 'status' => 'active']);
        $this->assertDatabaseHas('user_invitations', ['id' => $inv['id'], 'status' => 'accepted']);
        $this->actingAs($baru, 'web')->get($url)->assertOk()->assertSee('tidak valid atau sudah dipakai');
        $this->actingAs($baru, 'web')->post(route('web.invitation.accept', ['token' => $inv['token']]))->assertSessionHasErrors('form');
    }

    public function test_token_tak_dikenal_dan_undangan_kedaluwarsa_ditolak(): void
    {
        $c = $this->company();
        $inv = $this->undang($c);
        $baru = User::factory()->create(['email' => 'baru@uji.test'])->fresh();

        $this->actingAs($baru, 'web')->get(route('web.invitation.show', ['token' => 'tidak-ada']))->assertOk()->assertSee('tidak valid');
        DB::table('user_invitations')->where('id', $inv['id'])->update(['kedaluwarsa_pada' => now()->subMinute()]);
        $this->actingAs($baru, 'web')->get(route('web.invitation.show', ['token' => $inv['token']]))->assertOk()->assertSee('kedaluwarsa');
        $this->actingAs($baru, 'web')->post(route('web.invitation.accept', ['token' => $inv['token']]))->assertSessionHasErrors('form');
        $this->assertDatabaseMissing('company_users', ['company_id' => $c->id, 'user_id' => $baru->id]);
    }
}
