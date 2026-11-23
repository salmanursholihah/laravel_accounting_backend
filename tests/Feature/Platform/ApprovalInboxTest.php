<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Platform\Actions\CreateCompany;
use App\Modules\Platform\Models\ApprovalRequest;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Models\CompanyUser;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Tenancy\CurrentCompany;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Kotak Persetujuan lewat HTTP (langkah 4k): kolom tambahan pengaju_nama, approver_nama, role_penyetuju, milik_saya,
 * isi tiap tab menurut pengguna, dan hak memutuskan. Pengajuan dibuat langsung di tabel dengan dokumen yang tidak ada,
 * sehingga `dokumen` kosong (controller menelan ModelNotFoundException); yang diuji di sini hanya kotaknya, bukan posting.
 * BELUM pernah dijalankan oleh penulisnya (tanpa MySQL/vendor); jalankan di MySQL 8 asli.
 */
class ApprovalInboxTest extends TestCase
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
        $this->co = app(CreateCompany::class)->handle($this->owner, ['nama' => 'PT Setuju ' . uniqid(), 'is_pkp' => false, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang']);
        $this->kasir = User::factory()->create(['name' => 'Sari Kasir']);
        CompanyUser::create(['company_id' => $this->co->id, 'user_id' => $this->kasir->id, 'status' => 'active', 'role_id' => Role::whereNull('company_id')->where('nama', 'Kasir')->value('id')]);
        $this->h = ['X-Company-Id' => $this->co->public_id];
    }

    private function pending(User $pengaju, string $aksi = 'post'): ApprovalRequest
    {
        // BelongsToCompany butuh perusahaan aktif saat menulis langsung ke model
        app(CurrentCompany::class)->set($this->co, CompanyUser::where(['company_id' => $this->co->id, 'user_id' => $this->owner->id])->firstOrFail());

        return ApprovalRequest::create([
            'company_id' => $this->co->id, 'rule_id' => null, 'doc_type' => 'sales_invoice', 'doc_id' => 987654, 'aksi' => $aksi,
            'pengaju' => $pengaju->id, 'approver_role_id' => Role::whereNull('company_id')->where('nama', 'Owner')->value('id'),
            'status' => ApprovalRequest::PENDING, 'alasan_void' => $aksi === 'void' ? 'Salah pelanggan' : null,
            'aktif_key' => ApprovalRequest::activeKey($this->co->id, 'sales_invoice', 987654, $aksi), 'diajukan_pada' => now(),
        ]);
    }

    public function test_inbox_menyertakan_nama_dan_penanda_milik_saya(): void
    {
        $this->pending($this->kasir);

        Sanctum::actingAs($this->owner);
        $this->withHeaders($this->h)->getJson('/api/v1/approvals?tab=waiting')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.pengaju_nama', 'Sari Kasir')
            ->assertJsonPath('data.0.role_penyetuju', 'Owner')
            ->assertJsonPath('data.0.milik_saya', false)
            ->assertJsonPath('data.0.approver_nama', null)
            ->assertJsonPath('data.0.dokumen.nomor', null);

        Sanctum::actingAs($this->kasir);
        $this->withHeaders($this->h)->getJson('/api/v1/approvals?tab=mine')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.milik_saya', true);
    }

    public function test_menunggu_saya_tidak_memuat_pengajuan_sendiri_dan_kasir_tidak_jadi_penyetuju(): void
    {
        $this->pending($this->kasir);
        $this->pending($this->owner, 'void');

        Sanctum::actingAs($this->owner);
        $this->withHeaders($this->h)->getJson('/api/v1/approvals?tab=waiting')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.pengaju_nama', 'Sari Kasir');

        Sanctum::actingAs($this->kasir);
        $this->withHeaders($this->h)->getJson('/api/v1/approvals?tab=waiting')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_pengaju_tidak_boleh_menyetujui_atau_menolak_miliknya_sendiri(): void
    {
        $req = $this->pending($this->kasir);

        Sanctum::actingAs($this->kasir);
        $this->withHeaders($this->h)->postJson("/api/v1/approvals/{$req->id}/approve")->assertForbidden();
        $this->withHeaders($this->h)->postJson("/api/v1/approvals/{$req->id}/reject", ['alasan' => 'x'])->assertForbidden();
        $this->assertSame(ApprovalRequest::PENDING, $req->fresh()->status);
    }

    public function test_tolak_wajib_alasan_dan_pengaju_bisa_menarik_kembali(): void
    {
        $req = $this->pending($this->kasir);

        Sanctum::actingAs($this->owner);
        $this->withHeaders($this->h)->postJson("/api/v1/approvals/{$req->id}/reject", [])->assertStatus(422);
        $this->assertSame(ApprovalRequest::PENDING, $req->fresh()->status);

        Sanctum::actingAs($this->kasir);
        $this->withHeaders($this->h)->postJson("/api/v1/approvals/{$req->id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');

        Sanctum::actingAs($this->owner);
        $this->withHeaders($this->h)->postJson("/api/v1/approvals/{$req->id}/approve")->assertStatus(409); // sudah tidak pending
        $this->withHeaders($this->h)->getJson('/api/v1/approvals?tab=history')->assertOk()
            ->assertJsonPath('data.0.status', 'cancelled');
    }
}
