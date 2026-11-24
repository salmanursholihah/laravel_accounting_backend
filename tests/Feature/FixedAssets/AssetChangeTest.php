<?php

namespace Tests\Feature\FixedAssets;

use App\Models\User;
use App\Models\Accounting\Account;
use App\Models\Accounting\AccountingPeriod;
use App\Services\Accounting\Periods\PeriodService;
use App\Exceptions\PostingException;
use App\Services\Accounting\Posting\PostingOrchestrator;
use App\Services\FixedAssets\Assets\FixedAssetService;
use App\Services\FixedAssets\Changes\AssetChangeService;
use App\Services\FixedAssets\Categories\AssetCategoryService;
use App\Services\FixedAssets\Depreciation\DepreciationService;
use App\Exceptions\FixedAssetException;
use App\Models\FixedAssets\AssetCategory;
use App\Models\FixedAssets\AssetChange;
use App\Models\FixedAssets\FixedAsset;
use App\Services\Platform\Actions\CreateCompany;
use App\Models\Platform\Company;
use App\Models\Platform\CompanyUser;
use App\Models\Platform\Role;
use App\Services\Platform\Tenancy\CurrentCompany;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Perubahan Aset Tetap (7D-3b2). BELUM pernah dijalankan oleh penulisnya: jalankan di MySQL 8 asli. */
class AssetChangeTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Company $co;
    private AssetCategory $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);

        $this->owner = User::factory()->create();
        $this->co = app(CreateCompany::class)->handle($this->owner, ['nama' => 'PT Ubah ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang']);
        $this->as($this->owner, $this->co);
        $this->cat = $this->makeCategory('KAT-A');
    }

    // ------------------------------------------------------------------------------------------ pembantu

    private function as(User $u, Company $c): void
    {
        app(CurrentCompany::class)->set($c, CompanyUser::where(['company_id' => $c->id, 'user_id' => $u->id])->firstOrFail());
        app(\App\Services\Platform\Access\PermissionChecker::class)->flush();
    }

    private function member(string $role): User
    {
        $u = User::factory()->create();
        CompanyUser::create(['company_id' => $this->co->id, 'user_id' => $u->id, 'status' => 'active', 'role_id' => Role::whereNull('company_id')->where('nama', $role)->value('id')]);

        return $u;
    }

    private function acc(string $kode): int
    {
        return (int) Account::query()->where('kode', $kode)->value('id');
    }

    private function makeCategory(string $kode): AssetCategory
    {
        return app(AssetCategoryService::class)->create([
            'kode' => $kode, 'nama' => "Kategori {$kode}", 'akun_aset_id' => $this->acc('1-2100'), 'akun_akumulasi_id' => $this->acc('1-2900'), 'akun_beban_id' => $this->acc('6-3000'),
        ], $this->owner);
    }

    private function asset(string $kode, string $harga = '12000000', int $umur = 12, ?AssetCategory $cat = null): FixedAsset
    {
        return app(FixedAssetService::class)->create([
            'kode' => $kode, 'nama' => "Aset {$kode}", 'category_id' => ($cat ?? $this->cat)->id, 'tanggal_perolehan' => '2026-01-10',
            'harga_perolehan' => $harga, 'nilai_residu' => '0', 'umur_bulan' => $umur,
        ], $this->owner);
    }

    private function periodId(int $bulan): int
    {
        return (int) AccountingPeriod::query()->where('bulan', $bulan)->value('id');
    }

    private function runDepreciation(int $bulan): array
    {
        return app(DepreciationService::class)->run($this->periodId($bulan), $this->owner);
    }

    private function draft(FixedAsset $a, string $tgl, array $over = []): AssetChange
    {
        return app(AssetChangeService::class)->create($over + ['tanggal' => $tgl, 'asset_id' => $a->id, 'alasan' => 'Koreksi'], $this->owner);
    }

    private function postChange(AssetChange $c)
    {
        return app(PostingOrchestrator::class)->post('asset_change', (int) $c->id, $this->owner);
    }

    private function voidChange(AssetChange $c): void
    {
        app(PostingOrchestrator::class)->void('asset_change', (int) $c->id, 'Salah', $this->owner);
    }

    private function nilaiBulan(FixedAsset $a, int $bulanKe): string
    {
        return (string) DB::table('depreciation_schedules')->where('asset_id', $a->id)->where('bulan_ke', $bulanKe)->value('nilai_penyusutan');
    }

    /** debit - kredit satu akun dari semua jurnal Perubahan Aset. */
    private function net(string $kode): string
    {
        return (string) DB::table('journal_lines as jl')->join('journals as j', 'j.id', '=', 'jl.journal_id')
            ->where('jl.company_id', $this->co->id)->where('jl.account_id', $this->acc($kode))->where('j.source_type', 'asset_change')
            ->selectRaw('COALESCE(SUM(jl.debit - jl.kredit), 0) AS s')->value('s');
    }

    private function assertMoney(string $expected, mixed $actual): void
    {
        $this->assertSame(0, bccomp($expected, (string) $actual, 4), "Diharapkan {$expected}, didapat {$actual}");
    }

    private function assertErr(string $code, callable $fn): void
    {
        try {
            $fn();
            $this->fail("Seharusnya ditolak: {$code}");
        } catch (FixedAssetException $e) {
            $this->assertSame($code, $e->errorCode);
        }
    }

    // ------------------------------------------------------------------------------------------ tes

    public function test_koreksi_umur_tanpa_jurnal_dan_hitung_ulang_mulai_bulan_berikutnya(): void
    {
        $a = $this->asset('C1');
        $this->runDepreciation(1);
        $this->runDepreciation(2);

        $c = $this->draft($a, '2026-02-15', ['umur_baru' => 24]);
        $r = $this->postChange($c);
        $this->assertSame([], $r->journalIds);
        $this->assertStringStartsWith('PAT', (string) $c->fresh()->nomor);
        $this->assertSame(0, DB::table('journals')->where('source_type', 'asset_change')->count());

        $a = $a->fresh();
        $this->assertSame(24, (int) $a->umur_bulan);
        $this->assertSame(3, (int) $a->susut_rebase_bulan);

        $this->runDepreciation(3); // (12.000.000 - 2.000.000) / (24 - 2)
        $this->assertMoney('454545.4545', $this->nilaiBulan($a, 3));
        // bulan lama tidak berubah
        $this->assertMoney('1000000', $this->nilaiBulan($a, 1));
        $this->assertMoney('1000000', $this->nilaiBulan($a, 2));
    }

    public function test_renovasi_membuat_jurnal_dan_menaikkan_dasar_penyusutan(): void
    {
        $a = $this->asset('C2');
        $this->runDepreciation(1);

        $c = $this->draft($a, '2026-01-20', ['tambah_harga' => '2400000', 'akun_sumber_id' => $this->acc('1-1110')]);
        $this->postChange($c);

        $this->assertMoney('2400000', $this->net('1-2100'));
        $this->assertMoney('-2400000', $this->net('1-1110'));
        $this->assertMoney('14400000', $a->fresh()->harga_perolehan);

        $this->runDepreciation(2); // (14.400.000 - 1.000.000) / (12 - 1)
        $this->assertMoney('1218181.8181', $this->nilaiBulan($a, 2));
    }

    public function test_perubahan_residu_menghitung_ulang_ke_depan(): void
    {
        $a = $this->asset('C3');
        $this->runDepreciation(1);
        $this->postChange($this->draft($a, '2026-01-20', ['residu_baru' => '1000000']));

        $this->runDepreciation(2); // (12.000.000 - 1.000.000 - 1.000.000) / 11
        $this->assertMoney('909090.9090', $this->nilaiBulan($a, 2));
    }

    public function test_penyusutan_awal_tanpa_perubahan_tetap_memakai_rumus_lama(): void
    {
        $a = $this->asset('C4', '10', 3); // 3,3333 per bulan; bulan 2 tidak boleh bergeser ke 3,33335
        $this->runDepreciation(1);
        $this->runDepreciation(2);
        $this->assertMoney('3.3333', $this->nilaiBulan($a, 1));
        $this->assertMoney('3.3333', $this->nilaiBulan($a, 2));
        $this->assertNull($a->fresh()->susut_rebase_bulan);
    }

    public function test_ditolak_bila_penyusutan_sampai_bulan_perubahan_belum_lengkap(): void
    {
        $a = $this->asset('C5');
        $this->runDepreciation(1);
        $c = $this->draft($a, '2026-02-15', ['umur_baru' => 24]); // Februari belum disusutkan
        $this->assertErr('depreciation_not_run', fn () => $this->postChange($c));
        $this->assertSame('draft', $c->fresh()->status);
        $this->assertSame(12, (int) $a->fresh()->umur_bulan);
    }

    public function test_ditolak_bila_sudah_disusutkan_sesudah_bulan_perubahan(): void
    {
        $a = $this->asset('C6');
        $this->runDepreciation(1);
        $this->runDepreciation(2);
        $c = $this->draft($a, '2026-01-20', ['umur_baru' => 24]);
        $this->assertErr('depreciation_after_change', fn () => $this->postChange($c));

        // setelah Februari dibatalkan, boleh
        app(DepreciationService::class)->void($this->periodId(2), 'Batal', $this->owner);
        $this->postChange($c);
        $this->assertSame(24, (int) $a->fresh()->umur_bulan);
    }

    public function test_validasi_angka_dan_pratinjau_tidak_menulis(): void
    {
        $a = $this->asset('C7');
        $svc = app(AssetChangeService::class);
        $this->runDepreciation(1);
        $this->runDepreciation(2);

        $this->assertErr('no_change', fn () => $this->draft($a, '2026-02-15'));
        $this->assertErr('account_invalid', fn () => $this->draft($a, '2026-02-15', ['tambah_harga' => '1000']));
        $this->assertErr('change_before_acquisition', fn () => $svc->preview($a->id, '2026-01-05', '0', 24, null, null));
        $this->assertErr('life_too_short', fn () => $svc->preview($a->id, '2026-02-15', '0', 2, null, null));            // sudah 2 bulan, minimal 3
        $this->assertErr('accumulated_exceeds_base', fn () => $svc->preview($a->id, '2026-02-15', '0', null, '11000000', null)); // dasar 1.000.000 < akumulasi 2.000.000
        $this->assertErr('validation', fn () => $svc->preview($a->id, '2026-02-15', '0', null, '12000000', null));        // residu >= harga

        $p = $svc->preview($a->id, '2026-02-15', '0', 24, null, null);
        $this->assertSame('2026-03-01', $p['mulai_berlaku']);
        $this->assertMoney('2000000', $p['akumulasi']);
        $this->assertMoney('454545.4545', $p['estimasi_bulanan']);
        $this->assertSame(0, AssetChange::query()->count());
        $this->assertSame(12, (int) $a->fresh()->umur_bulan);
    }

    public function test_aset_yang_sudah_habis_disusutkan_atau_dilepas_ditolak(): void
    {
        $a = $this->asset('C8', '3000000', 3);
        $this->assertErr('asset_fully_depreciated', fn () => app(AssetChangeService::class)->preview($a->id, '2026-03-15', '0', 12, null, null));

        DB::table('fixed_assets')->where('id', $a->id)->update(['status' => 'dilepas']);
        $this->assertErr('asset_disposed', fn () => $this->draft($a, '2026-01-20', ['umur_baru' => 12]));
    }

    public function test_void_memulihkan_aset_dan_diblokir_penyusutan_sesudahnya(): void
    {
        $a = $this->asset('C9');
        $this->runDepreciation(1);
        $this->runDepreciation(2);
        $c = $this->draft($a, '2026-02-15', ['umur_baru' => 24]);
        $this->postChange($c);
        $this->runDepreciation(3);

        try {
            $this->voidChange($c);
            $this->fail('Seharusnya ditolak.');
        } catch (PostingException $e) {
            $this->assertSame('has_active_children', $e->errorCode);
        }
        $this->assertSame('posted', $c->fresh()->status);
        $this->assertSame(24, (int) $a->fresh()->umur_bulan);

        app(DepreciationService::class)->void($this->periodId(3), 'Batal', $this->owner);
        $this->voidChange($c);

        $a = $a->fresh();
        $this->assertSame('void', $c->fresh()->status);
        $this->assertSame(12, (int) $a->umur_bulan);
        $this->assertNull($a->susut_rebase_bulan);

        $this->runDepreciation(3); // kembali ke rumus awal
        $this->assertMoney('1000000', $this->nilaiBulan($a, 3));
    }

    public function test_void_renovasi_membalik_jurnal_dan_urutan_void_terbalik(): void
    {
        $a = $this->asset('C10');
        $this->runDepreciation(1);
        $reno = $this->draft($a, '2026-01-20', ['tambah_harga' => '1200000', 'akun_sumber_id' => $this->acc('1-1110')]);
        $this->postChange($reno);
        $umur = $this->draft($a, '2026-01-25', ['umur_baru' => 24]);
        $this->postChange($umur);

        try {
            $this->voidChange($reno); // ada perubahan lebih baru
            $this->fail('Seharusnya ditolak.');
        } catch (PostingException $e) {
            $this->assertSame('has_active_children', $e->errorCode);
        }

        $this->voidChange($umur);
        $this->voidChange($reno);
        $this->assertMoney('0', $this->net('1-2100'));
        $this->assertMoney('0', $this->net('1-1110'));
        $a = $a->fresh();
        $this->assertMoney('12000000', $a->harga_perolehan);
        $this->assertSame(12, (int) $a->umur_bulan);
    }

    public function test_draf_hanya_bisa_diubah_dan_dihapus_selama_draft(): void
    {
        $a = $this->asset('C11');
        $svc = app(AssetChangeService::class);
        $c = $this->draft($a, '2026-01-20', ['umur_baru' => 24]);

        $u = $svc->update($c->id, ['umur_baru' => 36, 'version' => 1], $this->owner);
        $this->assertSame(36, (int) $u->umur_baru);
        $this->assertSame(2, (int) $u->version);
        $this->assertErr('edit_conflict', fn () => $svc->update($c->id, ['umur_baru' => 48, 'version' => 1], $this->owner));

        $this->postChange($c);
        $this->assertErr('not_draft', fn () => $svc->update($c->id, ['umur_baru' => 48], $this->owner));
        $this->assertErr('not_draft', fn () => $svc->delete($c->id, $this->owner));

        $d = $this->draft($a, '2026-01-28', ['umur_baru' => 48]);
        $svc->delete($d->id, $this->owner);
        $this->assertSame(1, AssetChange::query()->count());
    }

    public function test_periode_terkunci_menolak_posting(): void
    {
        $a = $this->asset('C12');
        $c = $this->draft($a, '2026-01-20', ['umur_baru' => 24]);
        app(PeriodService::class)->close(AccountingPeriod::query()->findOrFail($this->periodId(1)), $this->owner);

        $this->expectException(\DomainException::class);
        $this->postChange($c);
    }

    public function test_isolasi_antar_perusahaan(): void
    {
        $a = $this->asset('C13');
        $c = $this->draft($a, '2026-01-20', ['umur_baru' => 24]);

        $owner2 = User::factory()->create();
        $co2 = app(CreateCompany::class)->handle($owner2, ['nama' => 'PT Lain ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang']);
        $this->as($owner2, $co2);

        $this->assertSame(0, AssetChange::query()->count());
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        app(AssetChangeService::class)->find((int) $c->id);
    }

    public function test_http_hak_akses_dan_alur(): void
    {
        $h = ['X-Company-Id' => $this->co->public_id];
        $a = $this->asset('C14');
        $this->runDepreciation(1);
        $body = ['tanggal' => '2026-01-20', 'asset_id' => $a->id, 'umur_baru' => 24, 'alasan' => 'Koreksi umur'];

        Sanctum::actingAs($this->member('Kasir'));
        $this->withHeaders($h)->postJson('/api/v1/asset-changes', $body)->assertForbidden();
        $this->withHeaders($h)->getJson('/api/v1/asset-changes')->assertForbidden();

        Sanctum::actingAs($this->member('Akuntan'));
        $this->withHeaders($h)->postJson('/api/v1/asset-changes', ['tanggal' => '2026-01-20'])->assertStatus(422);
        $this->withHeaders($h)->getJson('/api/v1/asset-changes/preview?asset_id=' . $a->id . '&tanggal=2026-01-20&umur_baru=24')
            ->assertOk()->assertJsonPath('data.rebase_sesudah', 2);
        $id = $this->withHeaders($h)->postJson('/api/v1/asset-changes', $body)->assertCreated()->json('data.id');
        $this->withHeaders($h)->postJson("/api/v1/documents/asset_change/{$id}/post")->assertOk();
        $this->withHeaders($h)->getJson("/api/v1/asset-changes/{$id}")->assertOk()
            ->assertJsonPath('data.status', 'posted')->assertJsonPath('data.sesudah.umur', 24);
        $this->withHeaders($h)->putJson("/api/v1/asset-changes/{$id}", ['umur_baru' => 36])->assertStatus(422)->assertJsonPath('code', 'not_draft');
    }
}
