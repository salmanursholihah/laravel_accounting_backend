<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Platform\Actions\CreateCompany;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Models\CompanyUser;
use App\Modules\Platform\Models\Role;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AccessAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Company $co;
    private array $h;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->owner = User::factory()->create();
        $this->co = app(CreateCompany::class)->handle($this->owner, ['nama' => 'PT Uji', 'tanggal_mulai_pembukuan' => '2026-01-01']);
        $this->h = ['X-Company-Id' => $this->co->public_id];
    }

    private function roleId(string $nama): int
    {
        return (int) Role::whereNull('company_id')->where('nama', $nama)->value('id');
    }

    private function member(string $role, ?Company $c = null, array $userAttrs = []): User
    {
        $u = User::factory()->create($userAttrs);
        CompanyUser::create([
            'company_id' => ($c ?? $this->co)->id, 'user_id' => $u->id,
            'role_id' => $this->roleId($role), 'status' => 'active',
        ]);

        return $u;
    }

    public function test_role_bawaan_hanya_bisa_diduplikat(): void
    {
        Sanctum::actingAs($this->member('Admin'));
        $kasir = $this->roleId('Kasir');

        $this->putJson("/api/v1/access-groups/$kasir", ['grants' => []], $this->h)->assertStatus(403);
        $this->deleteJson("/api/v1/access-groups/$kasir", [], $this->h)->assertStatus(403);

        $id = $this->postJson('/api/v1/access-groups', ['nama' => 'Kasir Senior', 'copy_from' => $kasir], $this->h)
            ->assertCreated()->json('data.id');

        $this->putJson("/api/v1/access-groups/$id", ['grants' => [['fitur' => 'faktur_penjualan', 'aksi' => 'view']]], $this->h)->assertOk();
        $this->assertSame(1, DB::table('role_permissions')->where('role_id', $id)->count());
        $this->assertDatabaseHas('audit_logs', ['entity_type' => 'role', 'entity_id' => $id, 'aksi' => 'update', 'company_id' => $this->co->id]);
    }

    public function test_admin_tidak_bisa_memberi_hak_khusus_yang_tidak_dimilikinya(): void
    {
        Sanctum::actingAs($this->member('Admin'));

        $this->postJson('/api/v1/access-groups', [
            'nama' => 'Terlalu Kuat', 'grants' => [['fitur' => 'khusus', 'aksi' => 'buka_kunci_periode']],
        ], $this->h)->assertStatus(403);

        $this->postJson('/api/v1/access-groups', [
            'nama' => 'Lihat HPP', 'grants' => [['fitur' => 'khusus', 'aksi' => 'lihat_hpp']],
        ], $this->h)->assertCreated();
    }

    public function test_role_yang_dipakai_tidak_bisa_dihapus(): void
    {
        Sanctum::actingAs($this->owner);
        $id = $this->postJson('/api/v1/access-groups', ['nama' => 'Staf', 'grants' => [['fitur' => 'dashboard', 'aksi' => 'view']]], $this->h)
            ->assertCreated()->json('data.id');

        $u = User::factory()->create();
        CompanyUser::create(['company_id' => $this->co->id, 'user_id' => $u->id, 'role_id' => $id, 'status' => 'active']);

        $this->deleteJson("/api/v1/access-groups/$id", [], $this->h)->assertStatus(422);
    }

    public function test_alur_undangan(): void
    {
        Sanctum::actingAs($this->owner);
        $kasir = $this->roleId('Kasir');

        $token = $this->postJson('/api/v1/users/invitations', ['email' => 'baru@uji.test', 'role_id' => $kasir], $this->h)
            ->assertCreated()->json('data.token');

        Sanctum::actingAs(User::factory()->create(['email' => 'lain@uji.test']));
        $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertStatus(403);

        $baru = User::factory()->create(['email' => 'baru@uji.test']);
        Sanctum::actingAs($baru);
        $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertOk()->assertJsonPath('data.public_id', $this->co->public_id);
        $this->assertDatabaseHas('company_users', ['company_id' => $this->co->id, 'user_id' => $baru->id, 'role_id' => $kasir, 'status' => 'active']);

        $this->postJson('/api/v1/invitations/accept', ['token' => $token])->assertStatus(404); // sekali pakai
    }

    public function test_aturan_ubah_pengguna(): void
    {
        $admin = $this->member('Admin');
        $kasir = $this->member('Kasir');
        $ownerM = CompanyUser::where('user_id', $this->owner->id)->first();
        $adminM = CompanyUser::where('user_id', $admin->id)->first();
        $kasirM = CompanyUser::where('user_id', $kasir->id)->first();

        Sanctum::actingAs($admin);
        $this->putJson("/api/v1/users/{$adminM->id}/status", ['status' => 'inactive'], $this->h)->assertStatus(422); // diri sendiri
        $this->putJson("/api/v1/users/{$ownerM->id}/status", ['status' => 'inactive'], $this->h)->assertStatus(403); // akun Owner
        $this->putJson("/api/v1/users/{$kasirM->id}/role", ['role_id' => $this->roleId('Owner')], $this->h)->assertStatus(403); // beri Owner
        $this->putJson("/api/v1/users/{$kasirM->id}/role", ['role_id' => $this->roleId('Gudang')], $this->h)->assertOk();
        $this->putJson("/api/v1/users/{$kasirM->id}/status", ['status' => 'inactive'], $this->h)->assertOk();

        // Anggota nonaktif langsung kehilangan akses
        Sanctum::actingAs($kasir);
        $this->getJson('/api/v1/users', $this->h)->assertStatus(403);
    }

    public function test_log_aktivitas_hanya_untuk_yang_berhak_dan_terisolasi(): void
    {
        $this->postJsonAs($this->owner, 'access-groups', ['nama' => 'Staf', 'grants' => [['fitur' => 'dashboard', 'aksi' => 'view']]]);

        Sanctum::actingAs($this->member('Akuntan'));
        $res = $this->getJson('/api/v1/activity-logs?entity_type=role', $this->h)->assertOk();
        $this->assertSame('create', $res->json('data.0.aksi'));

        Sanctum::actingAs($this->member('Kasir'));
        $this->getJson('/api/v1/activity-logs', $this->h)->assertStatus(403);

        // Perusahaan lain tidak melihat log maupun role custom perusahaan ini
        $ownerB = User::factory()->create();
        $coB = app(CreateCompany::class)->handle($ownerB, ['nama' => 'PT B', 'tanggal_mulai_pembukuan' => '2026-01-01']);
        Sanctum::actingAs($ownerB);
        $hB = ['X-Company-Id' => $coB->public_id];
        $this->getJson('/api/v1/activity-logs?entity_type=role', $hB)->assertOk()->assertJsonCount(0, 'data');

        $roleA = (int) Role::where('company_id', $this->co->id)->value('id');
        $this->getJson("/api/v1/access-groups/$roleA", $hB)->assertStatus(404);
    }

    private function postJsonAs(User $u, string $path, array $body): void
    {
        Sanctum::actingAs($u);
        $this->postJson("/api/v1/$path", $body, $this->h)->assertCreated();
    }
}
