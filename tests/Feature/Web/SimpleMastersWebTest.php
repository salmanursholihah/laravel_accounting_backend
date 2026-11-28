<?php

namespace Tests\Feature\Web;

use App\Models\User;
use App\Services\Accounting\Masters\SimpleMasterService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * Master sederhana: Pengiriman, FOB, Kategori Pelanggan/Penjualan/Pemasok (/panel/...). Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=SimpleMastersWebTest
 */
class SimpleMastersWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    /** @return array<string, array{table:string, judul:string, extra:array, ubah:array}> */
    private function cases(): array
    {
        return [
            'shipping-methods' => ['table' => 'shipping_methods', 'judul' => 'Pengiriman', 'extra' => [], 'ubah' => []],
            'fob-terms' => ['table' => 'fob_terms', 'judul' => 'FOB', 'extra' => ['penanggung_jawab_kirim' => 'penjual'], 'ubah' => ['penanggung_jawab_kirim' => 'pembeli']],
            'customer-categories' => ['table' => 'customer_categories', 'judul' => 'Kategori Pelanggan', 'extra' => ['level_harga_default' => 3], 'ubah' => ['level_harga_default' => 5]],
            'sales-categories' => ['table' => 'sales_categories', 'judul' => 'Kategori Penjualan', 'extra' => [], 'ubah' => []],
            'supplier-categories' => ['table' => 'supplier_categories', 'judul' => 'Kategori Pemasok', 'extra' => [], 'ubah' => []],
        ];
    }

    private function seedRow(string $res, $c, string $kode = 'S-1', array $extra = []): int
    {
        $cfg = $this->cases()[$res];

        return (int) $this->in($c, fn () => app(SimpleMasterService::class)->create($res, ['kode' => $kode, 'nama' => "Nama {$kode}"] + $cfg['extra'] + $extra, $this->owner))->id;
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        foreach (array_keys($this->cases()) as $res) {
            $this->get(route("web.masters.{$res}.index"))->assertRedirect(route('web.login'));
        }
    }

    public function test_tambah_lalu_tampil_di_daftar(): void
    {
        $c = $this->company();
        foreach ($this->cases() as $res => $cfg) {
            $this->as($this->owner, $c)->post(route("web.masters.{$res}.store"), ['kode' => 'TB-1', 'nama' => 'Contoh Satu'] + $cfg['extra'])
                ->assertRedirect(route("web.masters.{$res}.index"))->assertSessionHas('success');
            $this->assertDatabaseHas($cfg['table'], ['company_id' => $c->id, 'kode' => 'TB-1', 'nama' => 'Contoh Satu', 'is_aktif' => 1, 'created_by' => $this->owner->id]);
            $this->as($this->owner, $c)->get(route("web.masters.{$res}.index"))->assertOk()->assertSee('Contoh Satu');
        }
    }

    public function test_validasi_wajib_isi(): void
    {
        $c = $this->company();
        foreach (array_keys($this->cases()) as $res) {
            $this->as($this->owner, $c)->post(route("web.masters.{$res}.store"), [])->assertSessionHasErrors(['kode', 'nama']);
        }
        $this->as($this->owner, $c)->post(route('web.masters.fob-terms.store'), ['kode' => 'F1', 'nama' => 'X', 'penanggung_jawab_kirim' => 'lain'])->assertSessionHasErrors('penanggung_jawab_kirim');
        $this->as($this->owner, $c)->post(route('web.masters.customer-categories.store'), ['kode' => 'C1', 'nama' => 'X', 'level_harga_default' => 11])->assertSessionHasErrors('level_harga_default');
    }

    public function test_kode_ganda_ditolak_dengan_pesan_service(): void
    {
        $c = $this->company();
        foreach ($this->cases() as $res => $cfg) {
            $this->seedRow($res, $c, 'DUP');
            $this->as($this->owner, $c)->post(route("web.masters.{$res}.store"), ['kode' => 'DUP', 'nama' => 'Lagi'] + $cfg['extra'])->assertSessionHasErrors('form');
            $this->assertSame(1, DB::table($cfg['table'])->where('company_id', $c->id)->where('kode', 'DUP')->count());
        }
    }

    public function test_ubah_nama_nonaktifkan_dan_kode_tidak_bisa_diganti(): void
    {
        $c = $this->company();
        foreach ($this->cases() as $res => $cfg) {
            $id = $this->seedRow($res, $c, 'UBH');
            $this->as($this->owner, $c)->put(route("web.masters.{$res}.update", $id), ['nama' => 'Nama Baru', 'is_aktif' => 0] + $cfg['ubah'] + $cfg['extra'])
                ->assertRedirect(route("web.masters.{$res}.index"))->assertSessionHas('success');
            $this->assertDatabaseHas($cfg['table'], ['id' => $id, 'kode' => 'UBH', 'nama' => 'Nama Baru', 'is_aktif' => 0] + $cfg['ubah']);
            $this->as($this->owner, $c)->put(route("web.masters.{$res}.update", $id), ['kode' => 'GANTI', 'nama' => 'X'] + $cfg['extra'])->assertSessionHasErrors('kode');
        }
    }

    public function test_halaman_tambah_dan_ubah_tampil(): void
    {
        $c = $this->company();
        foreach ($this->cases() as $res => $cfg) {
            $id = $this->seedRow($res, $c, 'HAL');
            $this->as($this->owner, $c)->get(route("web.masters.{$res}.create"))->assertOk()->assertSee($cfg['judul']);
            $this->as($this->owner, $c)->get(route("web.masters.{$res}.edit", $id))->assertOk()->assertSee('Nama HAL');
        }
    }

    public function test_hapus_yang_belum_dipakai_berhasil(): void
    {
        $c = $this->company();
        foreach ($this->cases() as $res => $cfg) {
            $id = $this->seedRow($res, $c, 'HPS');
            $this->as($this->owner, $c)->delete(route("web.masters.{$res}.destroy", $id))->assertRedirect(route("web.masters.{$res}.index"))->assertSessionHas('success');
            $this->assertDatabaseMissing($cfg['table'], ['id' => $id]);
        }
    }

    public function test_akun_biaya_pengiriman_harus_akun_beban(): void
    {
        $c = $this->company();
        $beban = $this->akun($c, 'ONGKIR', 'expense');
        $aset = $this->akun($c, 'KAS-X', 'asset');

        $this->as($this->owner, $c)->post(route('web.masters.shipping-methods.store'), ['kode' => 'JNE', 'nama' => 'JNE', 'akun_biaya_id' => $aset])->assertSessionHasErrors('form');
        $this->assertDatabaseMissing('shipping_methods', ['company_id' => $c->id, 'kode' => 'JNE']);
        $this->as($this->owner, $c)->post(route('web.masters.shipping-methods.store'), ['kode' => 'JNE', 'nama' => 'JNE', 'akun_biaya_id' => $beban])->assertSessionHas('success');
        $this->assertDatabaseHas('shipping_methods', ['company_id' => $c->id, 'kode' => 'JNE', 'akun_biaya_id' => $beban]);
    }

    public function test_data_perusahaan_lain_tidak_terlihat_dan_edit_404(): void
    {
        $a = $this->company();
        $b = $this->company();
        foreach ($this->cases() as $res => $cfg) {
            $id = $this->seedRow($res, $a, 'MILIK-A');
            $this->as($this->owner, $b)->get(route("web.masters.{$res}.index"))->assertOk()->assertDontSee('Nama MILIK-A');
            $this->as($this->owner, $b)->get(route("web.masters.{$res}.edit", $id))->assertNotFound();
            $this->as($this->owner, $b)->put(route("web.masters.{$res}.update", $id), ['nama' => 'Curi'] + $cfg['extra'])->assertNotFound();
            $this->as($this->owner, $b)->delete(route("web.masters.{$res}.destroy", $id))->assertNotFound();
        }
    }

    public function test_menu_menampilkan_semua_master(): void
    {
        $c = $this->company();
        $html = $this->as($this->owner, $c)->get(route('web.masters.sales-categories.index'))->assertOk();
        foreach ($this->cases() as $cfg) {
            $html->assertSee($cfg['judul']);
        }
    }

    public function test_peran_tanpa_hak_ditolak_403(): void
    {
        $c = $this->company();
        $gudang = $this->anggota($c, 'Gudang');

        $this->as($gudang, $c)->get(route('web.masters.customer-categories.index'))->assertForbidden();
        $this->as($gudang, $c)->get(route('web.masters.shipping-methods.create'))->assertForbidden();
    }
}
