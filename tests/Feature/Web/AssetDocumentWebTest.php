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
 * Panel Web Perubahan dan Disposisi Aset Tetap (/panel/aset-tetap/perubahan, /panel/aset-tetap/disposisi).
 * Jalankan: php artisan test --filter=AssetDocumentWebTest
 */
class AssetDocumentWebTest extends TestCase
{
    use RefreshDatabase;

    private const CHG = '/panel/aset-tetap/perubahan';
    private const DSP = '/panel/aset-tetap/disposisi';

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

    private function disposal(): ?object
    {
        return DB::table('asset_disposals')->where('company_id', $this->co->id)->orderByDesc('id')->first();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(self::CHG)->assertRedirect(route('web.login'));
        $this->get(self::DSP)->assertRedirect(route('web.login'));
    }

    public function test_semua_halaman_tampil(): void
    {
        foreach ([self::CHG, self::DSP] as $path) {
            $this->web()->get($path)->assertOk();
            $this->web()->get($path . '/baru')->assertOk()->assertSee('Simpan Draft')->assertSee('Pratinjau');
        }
    }

    public function test_perubahan_draft_ubah_dan_hapus(): void
    {
        $this->web()->post(self::CHG, ['asset_id' => $this->asset, 'tanggal' => '2026-01-20', 'tambah_harga' => '', 'umur_baru' => '24', 'alasan' => 'Koreksi umur'])
            ->assertSessionHasNoErrors();
        $c = DB::table('asset_changes')->where('company_id', $this->co->id)->first();
        $this->assertSame('draft', $c->status);
        $this->assertSame(24, (int) $c->umur_baru);

        $this->web()->get(self::CHG . "/{$c->id}")->assertOk()->assertSee('Draft')->assertSee('Koreksi umur');
        $this->web()->get(self::CHG . "/{$c->id}/ubah")->assertOk()->assertSee('Simpan Draft');
        $this->web()->put(self::CHG . "/{$c->id}", [
            'version' => 1, 'asset_id' => $this->asset, 'tanggal' => '2026-01-20', 'tambah_harga' => '', 'umur_baru' => '36', 'alasan' => 'Koreksi umur lagi',
        ])->assertSessionHasNoErrors();
        $this->assertSame(36, (int) DB::table('asset_changes')->where('id', $c->id)->value('umur_baru'));

        $this->web()->delete(self::CHG . "/{$c->id}")->assertSessionHas('success');
        $this->assertSame(0, DB::table('asset_changes')->where('company_id', $this->co->id)->count());
    }

    public function test_perubahan_tanpa_isian_atau_tambahan_tanpa_akun_ditolak(): void
    {
        $this->web()->post(self::CHG, ['asset_id' => $this->asset, 'tanggal' => '2026-01-20', 'alasan' => 'Kosong'])->assertSessionHasErrors('form');
        $this->web()->post(self::CHG, ['asset_id' => $this->asset, 'tanggal' => '2026-01-20', 'tambah_harga' => '1000000', 'alasan' => 'Renovasi'])->assertSessionHasErrors('form');
        $this->assertSame(0, DB::table('asset_changes')->where('company_id', $this->co->id)->count());
    }

    public function test_pratinjau_disposisi_tampil(): void
    {
        $this->web()->get(self::DSP . '/pratinjau?' . http_build_query(['asset_id' => $this->asset, 'tanggal' => '2026-01-20', 'nilai_pelepasan' => '0']))
            ->assertOk()->assertSee('Pratinjau Disposisi Aset Tetap')->assertSee('Jurnal');
    }

    public function test_disposisi_draft_ganda_dan_akun_wajib(): void
    {
        $this->web()->post(self::DSP, ['asset_id' => $this->asset, 'tanggal' => '2026-01-20', 'nilai_pelepasan' => '5000000', 'alasan' => 'Dijual'])->assertSessionHasErrors('form');

        $this->web()->post(self::DSP, ['asset_id' => $this->asset, 'tanggal' => '2026-01-20', 'nilai_pelepasan' => '', 'alasan' => 'Rusak berat'])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('asset_disposals')->where('company_id', $this->co->id)->count());

        $this->web()->post(self::DSP, ['asset_id' => $this->asset, 'tanggal' => '2026-01-21', 'nilai_pelepasan' => '', 'alasan' => 'Ganda'])->assertSessionHasErrors('form');
        $this->assertSame(1, DB::table('asset_disposals')->where('company_id', $this->co->id)->count());
    }

    public function test_disposisi_posting_dan_void(): void
    {
        $this->web()->post(self::DSP, ['asset_id' => $this->asset, 'tanggal' => '2026-01-20', 'nilai_pelepasan' => '', 'alasan' => 'Rusak berat'])->assertSessionHasNoErrors();
        $id = (int) $this->disposal()->id;

        $this->web()->post(self::DSP . "/{$id}/posting")->assertSessionHas('success');
        $d = $this->disposal();
        $this->assertSame('posted', $d->status);
        $this->assertNotEmpty($d->nomor);
        $this->assertSame('dilepas', DB::table('fixed_assets')->where('id', $this->asset)->value('status'));

        $this->web()->post(self::DSP . "/{$id}/void", ['alasan' => 'salah aset'])->assertSessionHas('success');
        $this->assertSame('void', $this->disposal()->status);
        $this->assertSame('aktif', DB::table('fixed_assets')->where('id', $this->asset)->value('status'));
    }
}
