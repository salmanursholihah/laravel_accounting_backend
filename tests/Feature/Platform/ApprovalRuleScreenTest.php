<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Platform\Actions\CreateCompany;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Models\CompanyUser;
use App\Modules\Platform\Models\Role;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Aturan persetujuan lewat HTTP (langkah 4l): nama role di daftar, pilihan form (role + jenis dokumen terdaftar),
 * hak ubah_preferensi, tambah/ubah/nonaktifkan/aktifkan ulang, aturan ganda dan kunci kondisi asing ditolak.
 * BELUM pernah dijalankan oleh penulisnya (tanpa PHP/MySQL); jalankan di MySQL 8 asli.
 */
class ApprovalRuleScreenTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $kasir;
    private Company $co;
    private array $h;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->owner = User::factory()->create(['name' => 'Budi Pemilik']);
        $this->co = app(CreateCompany::class)->handle($this->owner, ['nama' => 'PT Aturan ' . uniqid(), 'is_pkp' => false, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang']);
        $this->kasir = User::factory()->create(['name' => 'Sari Kasir']);
        CompanyUser::create(['company_id' => $this->co->id, 'user_id' => $this->kasir->id, 'status' => 'active', 'role_id' => $this->roleId('Kasir')]);
        $this->h = ['X-Company-Id' => $this->co->public_id];
    }

    private function roleId(string $nama): int
    {
        return (int) Role::whereNull('company_id')->where('nama', $nama)->value('id');
    }

    public function test_daftar_menyertakan_nama_role_penyetuju_dan_pilihan_form(): void
    {
        Sanctum::actingAs($this->owner);
        $this->withHeaders($this->h)->postJson('/api/v1/approval-rules', [
            'doc_type' => 'sales_invoice', 'aksi' => 'post', 'kondisi_json' => ['amount_gte' => 1000000], 'approver_role_id' => $this->roleId('Akuntan'),
        ])->assertCreated()->assertJsonPath('data.approver_role_nama', 'Akuntan');

        $list = $this->withHeaders($this->h)->getJson('/api/v1/approval-rules')->assertOk();
        $row = collect($list->json('data'))->firstWhere('doc_type', 'sales_invoice');
        $this->assertSame('Akuntan', $row['approver_role_nama']);
        $this->assertSame(1000000, (int) $row['kondisi_json']['amount_gte']);

        $opt = $this->withHeaders($this->h)->getJson('/api/v1/approval-rules/options')->assertOk();
        $names = collect($opt->json('data.roles'))->pluck('nama')->all();
        $this->assertContains('Owner', $names);
        $this->assertContains('Akuntan', $names);
        $this->assertContains('sales_invoice', $opt->json('data.doc_types'));
    }

    public function test_peran_tanpa_hak_ubah_preferensi_ditolak(): void
    {
        Sanctum::actingAs($this->kasir);
        $this->withHeaders($this->h)->getJson('/api/v1/approval-rules')->assertForbidden();
        $this->withHeaders($this->h)->getJson('/api/v1/approval-rules/options')->assertForbidden();
        $this->withHeaders($this->h)->postJson('/api/v1/approval-rules', ['doc_type' => 'sales_invoice', 'aksi' => 'post', 'approver_role_id' => $this->roleId('Owner')])->assertForbidden();
    }

    public function test_ubah_nonaktifkan_dan_aktifkan_ulang_tanpa_menghapus(): void
    {
        Sanctum::actingAs($this->owner);
        $id = $this->withHeaders($this->h)->postJson('/api/v1/approval-rules', [
            'doc_type' => 'sales_invoice', 'aksi' => 'post', 'kondisi_json' => ['amount_gte' => 1000000, 'creator_role_not_in' => ['Akuntan']], 'approver_role_id' => $this->roleId('Akuntan'),
        ])->assertCreated()->json('data.id');

        // kondisi dikosongkan (null) dan penyetuju diganti; jenis dokumen dan aksi tidak ikut berubah
        $this->withHeaders($this->h)->putJson("/api/v1/approval-rules/{$id}", ['doc_type' => 'cash_payment', 'aksi' => 'void', 'kondisi_json' => null, 'approver_role_id' => $this->roleId('Owner')])
            ->assertOk()->assertJsonPath('data.doc_type', 'sales_invoice')->assertJsonPath('data.aksi', 'post')
            ->assertJsonPath('data.kondisi_json', null)->assertJsonPath('data.approver_role_nama', 'Owner');

        $this->withHeaders($this->h)->deleteJson("/api/v1/approval-rules/{$id}")->assertOk()->assertJsonPath('data.is_aktif', false);
        $this->assertDatabaseHas('approval_rules', ['id' => $id, 'is_aktif' => false]);

        $this->withHeaders($this->h)->putJson("/api/v1/approval-rules/{$id}", ['is_aktif' => true])->assertOk()->assertJsonPath('data.is_aktif', true);
        $this->assertDatabaseHas('approval_rules', ['id' => $id, 'is_aktif' => true]);
    }

    public function test_aturan_ganda_kunci_kondisi_asing_dan_role_asing_ditolak(): void
    {
        Sanctum::actingAs($this->owner);
        $body = ['doc_type' => 'sales_invoice', 'aksi' => 'post', 'approver_role_id' => $this->roleId('Owner')];
        $this->withHeaders($this->h)->postJson('/api/v1/approval-rules', $body)->assertCreated();
        $this->withHeaders($this->h)->postJson('/api/v1/approval-rules', $body)->assertStatus(422)->assertJsonValidationErrors('doc_type');

        $this->withHeaders($this->h)->postJson('/api/v1/approval-rules', ['doc_type' => 'cash_payment', 'aksi' => 'post', 'kondisi_json' => ['kunci_asing' => 1], 'approver_role_id' => $this->roleId('Owner')])
            ->assertStatus(422)->assertJsonValidationErrors('kondisi_json');
        $this->withHeaders($this->h)->postJson('/api/v1/approval-rules', ['doc_type' => 'cash_payment', 'aksi' => 'post', 'approver_role_id' => 999999])
            ->assertStatus(422)->assertJsonValidationErrors('approver_role_id');
        $this->withHeaders($this->h)->postJson('/api/v1/approval-rules', ['doc_type' => 'bukan_dokumen', 'aksi' => 'post', 'approver_role_id' => $this->roleId('Owner')])
            ->assertStatus(422)->assertJsonValidationErrors('doc_type');
    }
}
