<?php

namespace Tests\Feature\Web;

use App\Models\Account;
use App\Models\Company;
use App\Models\User;
use App\Services\FixedAssets\Assets\FixedAssetService;
use App\Services\FixedAssets\Categories\AssetCategoryService;
use App\Services\Platform\Actions\CreateCompany;
use App\Services\Platform\Tenancy\CurrentCompany;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Panel Web Lokasi Aset dan Pindah Aset (/panel/aset-tetap/lokasi, /panel/aset-tetap/pindah).
 * Jalankan: php artisan test --filter=AssetTransferWebTest
 */
class AssetTransferWebTest extends TestCase
{
    use RefreshDatabase;

    private const LOK = '/panel/aset-tetap/lokasi';
    private const PINDAH = '/panel/aset-tetap/pindah';

    private User $owner;
    private Company $co;
    private int $asset;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        $this->co = app(CreateCompany::class)->handle($this->owner, [
            'nama' => 'PT Lokasi ' . uniqid(), 'is_pkp' => true, 'tanggal_mulai_pembukuan' => '2026-01-01', 'template' => 'dagang',
        ]);
        app(CurrentCompany::class)->runAs($this->co, function () {
            $acc = fn (string $kode) => (int) Account::query()->where('kode', $kode)->value('id');
            $cat = app(AssetCategoryService::class)->create([
                'kode' => 'KAT-A', 'nama' => 'Kategori A', 'akun_aset_id' => $acc('1-2100'), 'akun_akumulasi_id' => $acc('1-2900'), 'akun_beban_id' => $acc('6-3000'),
            ], $this->owner);
            $this->asset = (int) app(FixedAssetService::class)->create([
                'kode' => 'A-1', 'nama' => 'Aset Satu', 'category_id' => $cat->id, 'tanggal_perolehan' => '2026-01-10',
                'harga_perolehan' => '12000000', 'nilai_residu' => '0', 'umur_bulan' => 12,
            ], $this->owner)->id;
        });
    }

    private function web(): static
    {
        return $this->actingAs($this->owner, 'web')->withSession(['active_company' => $this->co->public_id]);
    }

    private function lokasi(string $kode): int
    {
        return (int) DB::table('asset_locations')->where('company_id', $this->co->id)->where('kode', $kode)->value('id');
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(self::LOK)->assertRedirect(route('web.login'));
        $this->get(self::PINDAH)->assertRedirect(route('web.login'));
    }

    public function test_semua_halaman_tampil(): void
    {
        $this->web()->get(self::LOK)->assertOk()->assertSee('Lokasi aset tetap');
        $this->web()->get(self::LOK . '/baru')->assertOk()->assertSee('Simpan');
        $this->web()->get(self::PINDAH)->assertOk()->assertSee('Pindahkan');
    }

    public function test_lokasi_tambah_ubah_duplikat_dan_hapus(): void
    {
        $this->web()->post(self::LOK, ['kode' => 'GD', 'nama' => 'Gedung'])->assertSessionHasNoErrors();
        $gd = $this->lokasi('GD');
        $this->assertGreaterThan(0, $gd);

        $this->web()->post(self::LOK, ['kode' => 'L1', 'nama' => 'Lantai 1', 'parent_id' => $gd])->assertSessionHasNoErrors();
        $this->web()->get(self::LOK)->assertOk()->assertSee('Gedung > Lantai 1');

        $l1 = $this->lokasi('L1');
        $this->web()->get(self::LOK . "/{$l1}/ubah")->assertOk()->assertSee('Lantai 1');
        $this->web()->put(self::LOK . "/{$l1}", ['kode' => 'L1', 'nama' => 'Lantai Satu', 'parent_id' => $gd, 'is_aktif' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('Lantai Satu', DB::table('asset_locations')->where('id', $l1)->value('nama'));

        $this->web()->post(self::LOK, ['kode' => 'GD', 'nama' => 'Kembar'])->assertSessionHasErrors('form');
        $this->assertSame(0, DB::table('asset_locations')->where('company_id', $this->co->id)->where('nama', 'Kembar')->count());

        $this->web()->delete(self::LOK . "/{$gd}")->assertSessionHas('error'); // masih punya sub-lokasi
        $this->web()->delete(self::LOK . "/{$l1}")->assertSessionHas('success');
        $this->assertSame(0, DB::table('asset_locations')->where('id', $l1)->count());
    }

    public function test_pindah_aset_mencatat_riwayat_tanpa_jurnal(): void
    {
        $this->web()->post(self::LOK, ['kode' => 'X', 'nama' => 'Ruang X'])->assertSessionHasNoErrors();
        $this->web()->post(self::LOK, ['kode' => 'Y', 'nama' => 'Ruang Y'])->assertSessionHasNoErrors();
        $x = $this->lokasi('X');
        $y = $this->lokasi('Y');
        $jurnal = DB::table('journals')->count();

        $this->web()->post(self::PINDAH, ['asset_id' => $this->asset, 'lokasi_tujuan_id' => $x, 'tanggal' => '2026-02-01', 'keterangan' => 'Penempatan awal'])->assertSessionHasNoErrors();
        $this->web()->post(self::PINDAH, ['asset_id' => $this->asset, 'lokasi_tujuan_id' => $y, 'tanggal' => '2026-03-01'])->assertSessionHasNoErrors();

        $this->assertSame($y, (int) DB::table('fixed_assets')->where('id', $this->asset)->value('location_id'));
        $this->assertSame(2, DB::table('asset_transfers')->where('asset_id', $this->asset)->count());
        $this->assertSame($jurnal, DB::table('journals')->count());
        $this->web()->get(self::PINDAH)->assertOk()->assertSee('Ruang X')->assertSee('Penempatan awal');
    }

    public function test_pindah_ke_lokasi_sama_atau_sebelum_perolehan_ditolak(): void
    {
        $this->web()->post(self::LOK, ['kode' => 'X', 'nama' => 'Ruang X'])->assertSessionHasNoErrors();
        $x = $this->lokasi('X');
        $this->web()->post(self::PINDAH, ['asset_id' => $this->asset, 'lokasi_tujuan_id' => $x, 'tanggal' => '2025-12-31'])->assertSessionHasErrors('form');
        $this->web()->post(self::PINDAH, ['asset_id' => $this->asset, 'lokasi_tujuan_id' => $x, 'tanggal' => '2026-02-01'])->assertSessionHasNoErrors();
        $this->web()->post(self::PINDAH, ['asset_id' => $this->asset, 'lokasi_tujuan_id' => $x, 'tanggal' => '2026-02-02'])->assertSessionHasErrors('form');
    }

    public function test_lokasi_berisi_aset_tidak_bisa_dinonaktifkan(): void
    {
        $this->web()->post(self::LOK, ['kode' => 'X', 'nama' => 'Ruang X'])->assertSessionHasNoErrors();
        $x = $this->lokasi('X');
        $this->web()->post(self::PINDAH, ['asset_id' => $this->asset, 'lokasi_tujuan_id' => $x, 'tanggal' => '2026-02-01'])->assertSessionHasNoErrors();

        $this->web()->put(self::LOK . "/{$x}", ['kode' => 'X', 'nama' => 'Ruang X', 'is_aktif' => '0'])->assertSessionHasErrors('form');
        $this->assertSame(1, (int) DB::table('asset_locations')->where('id', $x)->value('is_aktif'));
    }
}
