<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Services\Platform\Auth\TotpService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Batch 6: login API tidak boleh melewati 2FA. Jalankan: php artisan test --filter=AuthTwoFactorApiTest */
class AuthTwoFactorApiTest extends TestCase
{
    use RefreshDatabase;

    private function spa(): static
    {
        return $this->withHeaders(['Origin' => 'http://localhost', 'Referer' => 'http://localhost']);
    }

    public function test_akun_ber_2fa_ditolak_di_login_api_walau_sandi_benar(): void
    {
        $u = User::factory()->create(['email' => 'dua@contoh.id', 'password' => 'rahasia123'])->fresh();
        $totp = app(TotpService::class);
        $totp->storeSecret($u, $totp->generateSecret());
        $u->forceFill(['two_factor_confirmed_at' => now()])->save();

        $this->spa()->postJson('/api/v1/auth/login', ['email' => 'dua@contoh.id', 'password' => 'rahasia123'])
            ->assertStatus(403)->assertJsonPath('code', 'two_factor_required');

        $this->assertGuest('web');
        $this->assertNull($u->fresh()->last_login);
    }

    public function test_sandi_salah_tetap_pesan_biasa_dan_akun_tanpa_2fa_tetap_bisa_masuk(): void
    {
        $u = User::factory()->create(['email' => 'satu@contoh.id', 'password' => 'rahasia123'])->fresh();
        $totp = app(TotpService::class);
        $totp->storeSecret($u, $totp->generateSecret()); // rahasia ada tetapi belum dikonfirmasi: 2FA belum aktif

        $this->spa()->postJson('/api/v1/auth/login', ['email' => 'satu@contoh.id', 'password' => 'salah'])->assertStatus(422);
        $this->spa()->postJson('/api/v1/auth/login', ['email' => 'satu@contoh.id', 'password' => 'rahasia123'])->assertOk();
    }
}
