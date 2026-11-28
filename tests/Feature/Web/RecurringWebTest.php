<?php

namespace Tests\Feature\Web;

use App\Models\User;
use App\Services\Hr\Recurring\RecurringService;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * Panel Web Transaksi Berulang (/panel/perusahaan/transaksi-berulang). Memerlukan MySQL asli.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=RecurringWebTest
 * Pembuatan draf otomatis (runDue) tidak lewat halaman ini dan tidak dites di sini.
 */
class RecurringWebTest extends TestCase
{
    use RefreshDatabase;
    use PanelTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
    }

    private function template($c, string $nama = 'Sewa Bulanan', ?User $by = null): int
    {
        return (int) $this->in($c, fn () => app(RecurringService::class)->create([
            'nama' => $nama, 'doc_type' => 'expense', 'template' => ['keterangan' => 'Sewa kantor'], 'frekuensi' => 'bulanan', 'mulai' => '2026-02-01',
        ], $by ?? $this->owner))['id'];
    }

    private function payload(array $o = []): array
    {
        return $o + ['nama' => 'Sewa Bulanan', 'doc_type' => 'expense', 'frekuensi' => 'bulanan', 'interval' => 1, 'mulai' => '2026-02-01', 'template_text' => '{"keterangan":"Sewa kantor"}'];
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get('/panel/perusahaan/transaksi-berulang')->assertRedirect(route('web.login'));
    }

    public function test_tambah_template_lalu_tampil_di_daftar(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.hr.recurring.store'), $this->payload())
            ->assertRedirect(route('web.hr.recurring.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('recurring_templates', ['company_id' => $c->id, 'nama' => 'Sewa Bulanan', 'doc_type' => 'expense', 'frekuensi' => 'bulanan', 'status' => 'aktif']);
        $this->as($this->owner, $c)->get(route('web.hr.recurring.index'))->assertOk()->assertSee('Sewa Bulanan');
    }

    public function test_json_tidak_valid_atau_kosong_ditolak(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.hr.recurring.store'), $this->payload(['template_text' => '{bukan json']))->assertSessionHasErrors('template');
        $this->as($this->owner, $c)->post(route('web.hr.recurring.store'), $this->payload(['template_text' => '{}']))->assertSessionHasErrors('template');
        $this->assertDatabaseMissing('recurring_templates', ['company_id' => $c->id]);
    }

    public function test_validasi_wajib_isi_dan_rentang_tanggal(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->post(route('web.hr.recurring.store'), ['doc_type' => 'ngawur', 'frekuensi' => 'kapan-kapan'])
            ->assertSessionHasErrors(['nama', 'doc_type', 'frekuensi', 'mulai']);
        $this->as($this->owner, $c)->post(route('web.hr.recurring.store'), $this->payload(['mulai' => '2026-05-01', 'selesai' => '2026-04-01']))
            ->assertSessionHasErrors('selesai');
    }

    public function test_ubah_dan_jeda(): void
    {
        $c = $this->company();
        $id = $this->template($c);

        $this->as($this->owner, $c)->put(route('web.hr.recurring.update', $id), $this->payload(['nama' => 'Sewa Baru', 'status' => 'jeda', 'interval' => 2]))
            ->assertRedirect(route('web.hr.recurring.index'))->assertSessionHas('success');

        $this->assertDatabaseHas('recurring_templates', ['id' => $id, 'nama' => 'Sewa Baru', 'status' => 'jeda', 'interval' => 2]);
        $this->as($this->owner, $c)->get(route('web.hr.recurring.edit', $id))->assertOk()->assertSee('Sewa kantor');
    }

    public function test_hapus_template(): void
    {
        $c = $this->company();
        $id = $this->template($c);

        $this->as($this->owner, $c)->delete(route('web.hr.recurring.destroy', $id))->assertSessionHas('success');
        $this->assertDatabaseMissing('recurring_templates', ['id' => $id]);
    }

    public function test_template_perusahaan_lain_tidak_terlihat_dan_edit_404(): void
    {
        $a = $this->company();
        $other = User::factory()->create()->fresh();
        $b = $this->company($other);
        $idb = $this->template($b, 'RHS-B', $other);

        $this->as($this->owner, $a)->get(route('web.hr.recurring.index'))->assertDontSee('RHS-B');
        $this->as($this->owner, $a)->get(route('web.hr.recurring.edit', $idb))->assertNotFound();
        $this->as($this->owner, $a)->delete(route('web.hr.recurring.destroy', $idb))->assertNotFound();
        $this->assertDatabaseHas('recurring_templates', ['id' => $idb]);
    }

    public function test_menu_menampilkan_transaksi_berulang(): void
    {
        $c = $this->company();

        $this->as($this->owner, $c)->get(route('web.hr.recurring.index'))->assertOk()->assertSee('Transaksi Berulang');
    }
}
