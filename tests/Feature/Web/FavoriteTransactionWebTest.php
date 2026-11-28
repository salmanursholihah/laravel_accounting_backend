<?php

namespace Tests\Feature\Web;

use App\Models\FavoriteTransaction;
use App\Models\User;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/** Panel Web Transaksi Favorit (/panel/perusahaan/transaksi-favorit). Memerlukan MySQL asli. Jalankan: php artisan test --filter=FavoriteTransactionWebTest */
class FavoriteTransactionWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function favorit($c, string $nama = 'Faktur Bulanan'): int
    {
        return (int) $this->in($c, fn () => FavoriteTransaction::create([
            'nama' => $nama, 'jenis_dokumen' => 'sales_invoice', 'is_aktif' => true, 'created_by' => $this->owner->id, 'updated_by' => $this->owner->id,
        ]))->id;
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/perusahaan/transaksi-favorit')->assertRedirect(route('web.login'));
    }

    public function test_tambah_lalu_tampil_dengan_label_jenis(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.company.favorites.store'), ['nama' => 'Faktur Rutin', 'jenis_dokumen' => 'sales_invoice'])
            ->assertRedirect(route('web.company.favorites.index'))->assertSessionHas('success');

        $this->as($this->owner, $c)->get(route('web.company.favorites.index'))->assertOk()->assertSee('Faktur Rutin')->assertSee('Faktur Penjualan');
    }

    public function test_validasi_jenis_dan_nama_ganda(): void
    {
        $c = $this->company();
        $this->favorit($c);

        $this->as($this->owner, $c)->post(route('web.company.favorites.store'), ['nama' => 'X', 'jenis_dokumen' => 'tidak_ada'])->assertSessionHasErrors('jenis_dokumen');
        $this->as($this->owner, $c)->post(route('web.company.favorites.store'), ['nama' => 'Faktur Bulanan', 'jenis_dokumen' => 'expense'])->assertSessionHasErrors('nama');
    }

    public function test_ubah_dan_nonaktifkan(): void
    {
        $c = $this->company();
        $id = $this->favorit($c);

        $this->as($this->owner, $c)->put(route('web.company.favorites.update', $id), ['nama' => 'Baru', 'jenis_dokumen' => 'expense', 'is_aktif' => 1])->assertSessionHas('success');
        $this->assertDatabaseHas('favorite_transactions', ['id' => $id, 'nama' => 'Baru', 'jenis_dokumen' => 'expense']);

        $this->as($this->owner, $c)->delete(route('web.company.favorites.destroy', $id))->assertSessionHas('success');
        $this->assertDatabaseHas('favorite_transactions', ['id' => $id, 'is_aktif' => 0]);
    }
}
