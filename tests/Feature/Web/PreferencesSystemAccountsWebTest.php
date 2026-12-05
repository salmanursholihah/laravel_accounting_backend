<?php

namespace Tests\Feature\Web;

use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/** Bagian Akun Default di /panel/pengaturan/preferensi. Memerlukan MySQL asli. Jalankan: php artisan test --filter=PreferencesSystemAccountsWebTest */
class PreferencesSystemAccountsWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function mapped(int $companyId, string $key): ?int
    {
        $id = DB::table('system_accounts')->where(['company_id' => $companyId, 'kunci_akun' => $key])->value('account_id');

        return $id ? (int) $id : null;
    }

    public function test_halaman_menampilkan_akun_default_yang_belum_diatur(): void
    {
        $c = $this->company(); // template dagang: tanpa Barang Dalam Proses

        $this->as($this->owner, $c)->get(route('web.settings.preferences.edit'))
            ->assertOk()
            ->assertSee('Akun default')
            ->assertSee('Barang Dalam Proses')
            ->assertSee('Belum diatur')
            ->assertSee('Buat akun standar');
    }

    public function test_buat_akun_standar_membuat_dan_memetakan(): void
    {
        $c = $this->company();
        $this->assertNull($this->mapped($c->id, 'barang_dalam_proses'));

        $this->as($this->owner, $c)->post(route('web.settings.preferences.system-accounts.create', 'barang_dalam_proses'))
            ->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('accounts', ['company_id' => $c->id, 'kode' => '1-1320', 'nama' => 'Barang Dalam Proses', 'tipe' => 'asset']);
        $this->assertNotNull($this->mapped($c->id, 'barang_dalam_proses'));
    }

    public function test_simpan_memetakan_akun_pilihan(): void
    {
        $c = $this->company();
        $akun = $this->akun($c, '1-9999', 'asset');

        $this->as($this->owner, $c)->put(route('web.settings.preferences.system-accounts.update'), ['akun' => ['barang_dalam_proses' => $akun]])
            ->assertRedirect()->assertSessionHas('success');

        $this->assertSame($akun, $this->mapped($c->id, 'barang_dalam_proses'));
    }

    public function test_tipe_akun_tidak_cocok_ditolak(): void
    {
        $c = $this->company();
        $beban = $this->akun($c, '6-9999', 'expense');

        $this->as($this->owner, $c)->put(route('web.settings.preferences.system-accounts.update'), ['akun' => ['barang_dalam_proses' => $beban]])
            ->assertRedirect()->assertSessionHasErrors(['akun'], null, 'akun');

        $this->assertNull($this->mapped($c->id, 'barang_dalam_proses'));
    }

    public function test_pengguna_tanpa_hak_tidak_bisa_menyimpan(): void
    {
        $c = $this->company();
        $kasir = $this->anggota($c, 'Kasir'); // role bawaan tanpa hak khusus 'ubah_preferensi'

        $this->as($kasir, $c)->put(route('web.settings.preferences.system-accounts.update'), ['akun' => ['barang_dalam_proses' => 1]])
            ->assertForbidden();
    }
}
