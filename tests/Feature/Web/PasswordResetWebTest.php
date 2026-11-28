<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * Batch 5: lupa dan reset kata sandi panel Web.
 * Jalankan: php artisan test --filter=PasswordResetWebTest
 */
class PasswordResetWebTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['email' => 'lupa@contoh.test', 'password' => 'KataLama123'])->fresh();
    }

    public function test_halaman_lupa_sandi_dan_tautan_di_halaman_masuk(): void
    {
        $this->get(route('web.password.request'))->assertOk()->assertSee('Kirim tautan reset');
        $this->get(route('web.login'))->assertOk()->assertSee(route('web.password.request'), false);
    }

    public function test_tautan_dikirim_untuk_akun_aktif_dan_menuju_halaman_panel(): void
    {
        Notification::fake();

        $this->post(route('web.password.email'), ['email' => 'lupa@contoh.test'])
            ->assertRedirect(route('web.password.request'))
            ->assertSessionHas('success');

        Notification::assertSentTo($this->user, ResetPassword::class, function ($n) {
            $url = $n->toMail($this->user)->actionUrl;

            return str_contains($url, '/panel/reset-sandi/') && str_contains($url, 'email=');
        });
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'user', 'entity_id' => $this->user->id, 'aksi' => 'reset_link']);
    }

    public function test_email_tidak_dikenal_dan_akun_ditangguhkan_mendapat_pesan_sama_tanpa_email(): void
    {
        Notification::fake();

        $pesan = 'Jika email terdaftar dan akunnya aktif, tautan reset kata sandi sudah dikirim. Periksa kotak masuk Anda.';

        $this->post(route('web.password.email'), ['email' => 'tidakada@contoh.test'])->assertSessionHas('success', $pesan);

        $this->user->forceFill(['status' => 'suspended'])->save();
        $this->post(route('web.password.email'), ['email' => 'lupa@contoh.test'])->assertSessionHas('success', $pesan);

        Notification::assertNothingSent();
    }

    public function test_format_email_salah_ditolak(): void
    {
        $this->post(route('web.password.email'), ['email' => 'bukan-email'])->assertSessionHasErrors('email');
    }

    public function test_reset_berhasil_mengganti_sandi_mencabut_token_api_dan_mencatat_audit(): void
    {
        $this->user->createToken('spa');
        $this->assertSame(1, $this->user->tokens()->count());
        $token = Password::broker()->createToken($this->user);

        $this->get(route('web.password.reset', ['token' => $token, 'email' => 'lupa@contoh.test']))
            ->assertOk()->assertSee('Simpan kata sandi')->assertSee('lupa@contoh.test');

        $this->post(route('web.password.update'), [
            'token' => $token, 'email' => 'lupa@contoh.test',
            'password' => 'KataBaru12345', 'password_confirmation' => 'KataBaru12345',
        ])->assertRedirect(route('web.login'))->assertSessionHas('success');

        $this->assertTrue(Hash::check('KataBaru12345', $this->user->fresh()->password));
        $this->assertFalse(Hash::check('KataLama123', $this->user->fresh()->password));
        $this->assertSame(0, $this->user->tokens()->count());
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'user', 'entity_id' => $this->user->id, 'aksi' => 'password_reset']);

        // Token hanya berlaku sekali.
        $this->post(route('web.password.update'), [
            'token' => $token, 'email' => 'lupa@contoh.test',
            'password' => 'LainLagi12345', 'password_confirmation' => 'LainLagi12345',
        ])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('KataBaru12345', $this->user->fresh()->password));
    }

    public function test_bisa_masuk_dengan_sandi_baru(): void
    {
        $token = Password::broker()->createToken($this->user);
        $this->post(route('web.password.update'), [
            'token' => $token, 'email' => 'lupa@contoh.test',
            'password' => 'KataBaru12345', 'password_confirmation' => 'KataBaru12345',
        ])->assertRedirect(route('web.login'));

        $this->post(route('web.login.store'), ['email' => 'lupa@contoh.test', 'password' => 'KataBaru12345'])
            ->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($this->user, 'web');
    }

    public function test_token_salah_atau_email_lain_ditolak_dan_sandi_tidak_berubah(): void
    {
        $token = Password::broker()->createToken($this->user);

        $this->post(route('web.password.update'), [
            'token' => 'token-ngawur', 'email' => 'lupa@contoh.test',
            'password' => 'KataBaru12345', 'password_confirmation' => 'KataBaru12345',
        ])->assertSessionHasErrors('email');

        $this->post(route('web.password.update'), [
            'token' => $token, 'email' => 'orang.lain@contoh.test',
            'password' => 'KataBaru12345', 'password_confirmation' => 'KataBaru12345',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('KataLama123', $this->user->fresh()->password));
    }

    public function test_sandi_pendek_atau_konfirmasi_beda_ditolak(): void
    {
        $token = Password::broker()->createToken($this->user);

        $this->post(route('web.password.update'), [
            'token' => $token, 'email' => 'lupa@contoh.test', 'password' => 'pendek', 'password_confirmation' => 'pendek',
        ])->assertSessionHasErrors('password');

        $this->post(route('web.password.update'), [
            'token' => $token, 'email' => 'lupa@contoh.test', 'password' => 'KataBaru12345', 'password_confirmation' => 'Beda12345678',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('KataLama123', $this->user->fresh()->password));
        $this->assertSame(1, DB::table('password_reset_tokens')->where('email', 'lupa@contoh.test')->count());
    }

    public function test_akun_ditangguhkan_tidak_bisa_reset_walau_punya_token(): void
    {
        $token = Password::broker()->createToken($this->user);
        $this->user->forceFill(['status' => 'suspended'])->save();

        $this->post(route('web.password.update'), [
            'token' => $token, 'email' => 'lupa@contoh.test',
            'password' => 'KataBaru12345', 'password_confirmation' => 'KataBaru12345',
        ])->assertSessionHasErrors('email');

        $this->assertTrue(Hash::check('KataLama123', $this->user->fresh()->password));
    }
}
