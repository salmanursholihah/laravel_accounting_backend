<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\User;
use App\Services\Platform\Auth\TotpService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Dasar tes SA-1 (kelas konkret memakai PanelTestHelpers sendiri karena anggotanya private) dan mengisi $this->owner di setUp. Jalankan: php artisan test --filter=SuperAdmin (MySQL 8 asli, seperti tes lain). */
abstract class SuperAdminTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
    }

    protected function totp(): TotpService
    {
        return app(TotpService::class);
    }

    protected function makeAdmin(string $email = 'sa1@platform.test', bool $twoFactor = true): User
    {
        $u = User::factory()->create(['email' => $email, 'password' => 'Rahasia12345'])->fresh();
        $u->forceFill(['is_admin_platform' => true])->save();
        if ($twoFactor) {
            $this->totp()->storeSecret($u, $this->totp()->generateSecret());
            $this->totp()->regenerateRecoveryCodes($u);
            $u->forceFill(['two_factor_confirmed_at' => now()])->save();
        }

        return $u->fresh();
    }

    /** Dua Super Admin aktif (batas minimum) + yang dipakai bertindak adalah yang pertama. */
    protected function duaAdmin(): array
    {
        return [$this->makeAdmin('sa1@platform.test'), $this->makeAdmin('sa2@platform.test')];
    }

    protected function asAdmin(User $a): static
    {
        return $this->actingAs($a, 'web')->withSession(['sa_2fa_ok' => true, 'login_at' => now()->timestamp]);
    }

    protected function kode(User $u): string
    {
        return $this->totp()->codeForStep($this->totp()->secretOf($u), $this->totp()->stepAt(time()));
    }
}
