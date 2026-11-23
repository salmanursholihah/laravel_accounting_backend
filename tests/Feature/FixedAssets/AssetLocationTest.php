<?php

namespace Tests\Feature\FixedAssets;

use App\Models\User;
use App\Modules\Accounting\ChartOfAccounts\Account;
use App\Modules\Accounting\Periods\AccountingPeriod;
use App\Modules\FixedAssets\Assets\FixedAssetService;
use App\Modules\FixedAssets\Categories\AssetCategoryService;
use App\Modules\FixedAssets\Depreciation\DepreciationService;
use App\Modules\FixedAssets\Locations\AssetLocationService;
use App\Modules\FixedAssets\Locations\AssetTransferService;
use App\Modules\FixedAssets\FixedAssetException;
use App\Modules\FixedAssets\Models\AssetCategory;
use App\Modules\FixedAssets\Models\FixedAsset;
use App\Modules\Platform\Actions\CreateCompany;
use App\Modules\Platform\Models\Company;
use App\Modules\Platform\Models\CompanyUser;
use App\Modules\Platform\Models\Role;
use App\Modules\Platform\Tenancy\CurrentCompany;
use Database\Seeders\RbacSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Lokasi Aset, Pindah Aset, Aset per Lokasi, dan penyusutan saldo menurun (7D-3a). BELUM pernah dijalankan oleh penulisnya: jalankan di MySQL 8 asli. */
class AssetLocationTest extends TestCase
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
        $this->co = app(CreateCompany::class)->handle($this->owner, ['nama' => 'PT Lepas ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang']);
        $this->as($this->owner, $this->co);

        $this->cat = app(AssetCategoryService::class)->create([
            'kode' => 'KAT-A', 'nama' => 'Kategori A', 'akun_aset_id' => $this->acc('1-2100'), 'akun_akumulasi_id' => $this->acc('1-2900'), 'akun_beban_id' => $this->acc('6-3000'),
        ], $this->owner);
    }

    // ------------------------------------------------------------------------------------------ pembantu

    private function as(User $u, Company $c): void
    {
        app(CurrentCompany::class)->set($c, CompanyUser::where(['company_id' => $c->id, 'user_id' => $u->id])->firstOrFail());
        app(\App\Modules\Platform\Access\PermissionChecker::class)->flush();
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

    /** 12.000.000 / 12 bulan = 1.000.000 per bulan, mulai Januari 2026. */
    private function asset(string $kode = 'A-1', string $harga = '12000000', int $umur = 12): FixedAsset
    {
        return app(FixedAssetService::class)->create([
            'kode' => $kode, 'nama' => "Aset {$kode}", 'category_id' => $this->cat->id, 'tanggal_perolehan' => '2026-01-10',
            'harga_perolehan' => $harga, 'nilai_residu' => '0', 'umur_bulan' => $umur,
        ], $this->owner);
    }

    private function depreciate(int ...$bulan): void
    {
        foreach ($bulan as $b) {
            app(DepreciationService::class)->run((int) AccountingPeriod::query()->where('bulan', $b)->value('id'), $this->owner);
        }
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


    private function loc(string $kode, ?int $parent = null): \App\Modules\FixedAssets\Models\AssetLocation
    {
        return app(AssetLocationService::class)->create(['kode' => $kode, 'nama' => "Lokasi {$kode}", 'parent_id' => $parent], $this->owner);
    }

    private function sm(string $kode, string $harga, int $umur, string $tarif): FixedAsset
    {
        return app(FixedAssetService::class)->create([
            'kode' => $kode, 'nama' => "Aset {$kode}", 'category_id' => $this->cat->id, 'tanggal_perolehan' => '2026-01-10',
            'harga_perolehan' => $harga, 'nilai_residu' => '0', 'umur_bulan' => $umur, 'metode' => 'saldo_menurun', 'tarif_tahunan' => $tarif,
        ], $this->owner);
    }

    // ------------------------------------------------------------------------------------------ lokasi

    public function test_pohon_lokasi_path_siklus_dan_kode_unik(): void
    {
        $svc = app(AssetLocationService::class);
        $a = $this->loc('GD');
        $b = $this->loc('LT1', (int) $a->id);
        $c = $this->loc('R1', (int) $b->id);

        $paths = collect($svc->list())->pluck('path', 'kode');
        $this->assertSame('Lokasi GD > Lokasi LT1 > Lokasi R1', $paths['R1']);

        $this->assertErr('location_cycle', fn () => $svc->update((int) $a->id, ['parent_id' => (int) $c->id], $this->owner)); // induk = keturunan sendiri
        $this->assertErr('location_cycle', fn () => $svc->update((int) $a->id, ['parent_id' => (int) $a->id], $this->owner));
        $this->assertErr('duplicate_code', fn () => $this->loc('GD'));
        $this->assertErr('location_in_use', fn () => $svc->delete((int) $a->id, $this->owner)); // punya sub-lokasi
    }

    public function test_pindah_aset_mengubah_lokasi_mencatat_riwayat_dan_tanpa_jurnal(): void
    {
        $x = $this->loc('X');
        $y = $this->loc('Y');
        $a = $this->asset();
        $jurnal = DB::table('journals')->count();
        $svc = app(AssetTransferService::class);

        $t1 = $svc->move((int) $a->id, (int) $x->id, '2026-02-01', 'Penempatan awal', $this->owner);
        $t2 = $svc->move((int) $a->id, (int) $y->id, '2026-03-01', null, $this->owner);

        $this->assertSame((int) $y->id, (int) $a->fresh()->location_id);
        $this->assertNull($t1->lokasi_asal_id);
        $this->assertSame((int) $x->id, (int) $t2->lokasi_asal_id);
        $this->assertSame($jurnal, DB::table('journals')->count()); // tanpa jurnal
        $this->assertCount(2, $svc->history((int) $a->id, null)['data']);

        $this->assertErr('same_location', fn () => $svc->move((int) $a->id, (int) $y->id, '2026-03-02', null, $this->owner));
        $this->assertErr('transfer_before_acquisition', fn () => $svc->move((int) $a->id, (int) $x->id, '2025-12-31', null, $this->owner));
    }

    public function test_pindah_ke_lokasi_nonaktif_atau_aset_dilepas_ditolak_dan_lokasi_berisi_aset_tidak_bisa_dinonaktifkan(): void
    {
        $x = $this->loc('X');
        $y = $this->loc('Y');
        $a = $this->asset();
        $svc = app(AssetTransferService::class);
        $locs = app(AssetLocationService::class);

        $svc->move((int) $a->id, (int) $x->id, '2026-02-01', null, $this->owner);
        $this->assertErr('location_in_use', fn () => $locs->update((int) $x->id, ['is_aktif' => false], $this->owner));

        $locs->update((int) $y->id, ['is_aktif' => false], $this->owner);
        $this->assertErr('location_inactive', fn () => $svc->move((int) $a->id, (int) $y->id, '2026-02-02', null, $this->owner));

        $a->forceFill(['status' => 'dilepas'])->save();
        $this->assertErr('asset_disposed', fn () => $svc->move((int) $a->id, (int) $x->id, '2026-02-03', null, $this->owner));
        $this->assertErr('location_in_use', fn () => $locs->delete((int) $x->id, $this->owner)); // punya riwayat dan aset
    }

    public function test_laporan_aset_per_lokasi_memakai_nilai_buku(): void
    {
        $x = $this->loc('X');
        $a = $this->asset('A-1');
        $this->asset('A-2'); // tanpa lokasi
        app(AssetTransferService::class)->move((int) $a->id, (int) $x->id, '2026-02-01', null, $this->owner);
        $this->depreciate(1, 2);

        $r = app(AssetLocationService::class)->report();
        $per = collect($r['data'])->keyBy('kode');

        $this->assertSame(1, $per['X']['jumlah_aset']);
        $this->assertMoney('12000000', $per['X']['harga_perolehan']);
        $this->assertMoney('10000000', $per['X']['nilai_buku']);
        $this->assertSame(2, $r['total']['jumlah_aset']);
        $this->assertMoney('20000000', $r['total']['nilai_buku']);
        $this->assertCount(2, $r['data']); // X dan "Tanpa lokasi"
    }

    // ------------------------------------------------------------------------------------------ saldo menurun

    public function test_saldo_menurun_hitungan_bulanan(): void
    {
        $a = $this->sm('SM-1', '12000000', 120, '24'); // 24%/tahun => 2%/bulan dari nilai buku awal
        $this->depreciate(1, 2);

        $rows = app(FixedAssetService::class)->schedule((int) $a->id);
        $this->assertMoney('240000', $rows[0]['nilai_penyusutan']);   // 12.000.000 x 2%
        $this->assertMoney('235200', $rows[1]['nilai_penyusutan']);   // 11.760.000 x 2%
        $this->assertMoney('11524800', $rows[1]['nilai_buku']);
    }

    public function test_saldo_menurun_bulan_terakhir_menutup_ke_residu_nol(): void
    {
        $a = $this->sm('SM-2', '12000000', 3, '50');
        $this->depreciate(1, 2, 3);

        $rows = app(FixedAssetService::class)->schedule((int) $a->id);
        $this->assertMoney('500000', $rows[0]['nilai_penyusutan']);
        $this->assertMoney('479166.6666', $rows[1]['nilai_penyusutan']);
        $this->assertMoney('12000000', $rows[2]['akumulasi']);
        $this->assertMoney('0', $rows[2]['nilai_buku']);
    }

    public function test_saldo_menurun_validasi_tarif_dan_metode_terkunci_setelah_ada_jadwal(): void
    {
        $this->assertErr('validation', fn () => app(FixedAssetService::class)->create([
            'kode' => 'SM-3', 'nama' => 'x', 'category_id' => $this->cat->id, 'tanggal_perolehan' => '2026-01-10', 'harga_perolehan' => '1000000', 'umur_bulan' => 12, 'metode' => 'saldo_menurun',
        ], $this->owner)); // tarif wajib
        $this->assertErr('validation', fn () => $this->sm('SM-4', '1000000', 12, '101'));

        $a = $this->asset();
        $this->depreciate(1);
        $this->assertErr('asset_locked', fn () => app(FixedAssetService::class)->update((int) $a->id, ['metode' => 'saldo_menurun', 'tarif_tahunan' => '20'], $this->owner));
    }

    // ------------------------------------------------------------------------------------------ hak akses, isolasi

    public function test_hak_akses_per_role(): void
    {
        $h = ['X-Company-Id' => $this->co->public_id];

        Sanctum::actingAs($this->member('Kasir'));
        $this->withHeaders($h)->getJson('/api/v1/asset-locations')->assertForbidden();
        $this->withHeaders($h)->postJson('/api/v1/asset-locations', ['kode' => 'Z', 'nama' => 'Z'])->assertForbidden();
        $this->withHeaders($h)->getJson('/api/v1/asset-location-report')->assertForbidden();

        Sanctum::actingAs($this->member('Akuntan'));
        $id = $this->withHeaders($h)->postJson('/api/v1/asset-locations', ['kode' => 'Z', 'nama' => 'Z'])->assertCreated()->json('data.id');
        $a = $this->asset();
        $this->withHeaders($h)->postJson('/api/v1/asset-transfers', ['asset_id' => $a->id, 'lokasi_tujuan_id' => $id, 'tanggal' => '2026-02-01'])->assertCreated();
        $this->withHeaders($h)->getJson('/api/v1/asset-location-report')->assertOk()->assertJsonPath('total.jumlah_aset', 1);
    }

    public function test_isolasi_lintas_perusahaan(): void
    {
        $x = $this->loc('X');
        $a = $this->asset();

        $owner2 = User::factory()->create();
        $co2 = app(CreateCompany::class)->handle($owner2, ['nama' => 'PT Lain ' . uniqid(), 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang']);
        $this->as($owner2, $co2);

        $this->assertSame([], app(AssetLocationService::class)->list());
        $this->expectException(ModelNotFoundException::class);
        app(AssetTransferService::class)->move((int) $a->id, (int) $x->id, '2026-02-01', null, $owner2);
    }
}
