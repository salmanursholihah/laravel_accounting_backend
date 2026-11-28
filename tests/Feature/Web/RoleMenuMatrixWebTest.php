<?php

namespace Tests\Feature\Web;

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\User;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Platform\Tenancy\CurrentCompany;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Web\Concerns\PanelTestHelpers;
use Tests\TestCase;

/**
 * Matriks hak role bawaan yang dirapikan (Akuntan tanpa Akses Grup/Pengguna; Kasir, Gudang, Purchasing tanpa
 * Karyawan/Gaji/Kontak/Akhir Bulan/Transaksi Berulang/Log) dan Salin role bawaan di Akses Grup.
 * Belum dijalankan oleh penyusun; jalankan: php artisan test --filter=RoleMenuMatrixWebTest
 */
class RoleMenuMatrixWebTest extends TestCase
{
    use PanelTestHelpers;
    use RefreshDatabase;

    private Company $co;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tax_defaults.seed_on_company_created' => true]);
        $this->seed(RbacSeeder::class);
        $this->owner = User::factory()->create()->fresh();
        $this->co = $this->company($this->owner);
    }

    private function boleh(User $u, string $fitur): bool
    {
        // PermissionChecker membaca keanggotaan dari CurrentCompany, jadi keanggotaan pengguna harus dipasang (seperti RbacTest).
        $membership = CompanyUser::query()->where('company_id', $this->co->id)->where('user_id', $u->id)->firstOrFail();
        app(CurrentCompany::class)->set($this->co, $membership->load('role'));
        app(PermissionChecker::class)->flush();

        return app(PermissionChecker::class)->can($u, $fitur, 'view');
    }

    /** @return array<string, array{0:string, 1:list<string>, 2:list<string>}> role => [role, boleh, tidak boleh] */
    private function matriks(): array
    {
        $sensitif = ['karyawan', 'gaji_tunjangan', 'kontak', 'proses_akhir_bulan', 'transaksi_berulang', 'log_aktivitas'];

        return [
            'Akuntan' => ['Akuntan', ['penomoran', 'preferensi', 'pajak', 'proses_akhir_bulan', 'jurnal_umum'], ['akses_grup', 'pengguna', 'desain_cetakan', 'accurate_store', 'karyawan', 'gaji_tunjangan']],
            'Kasir' => ['Kasir', ['pajak', 'syarat_pembayaran', 'pengiriman', 'fob', 'kalender', 'faktur_penjualan'], array_merge($sensitif, ['akses_grup', 'pengguna'])],
            'Gudang' => ['Gudang', ['pengiriman', 'fob', 'kalender', 'barang_per_gudang'], array_merge($sensitif, ['akses_grup', 'pengguna', 'pajak'])],
            'Purchasing' => ['Purchasing', ['pajak', 'syarat_pembayaran', 'pengiriman', 'fob', 'kalender', 'faktur_pembelian'], array_merge($sensitif, ['akses_grup', 'pengguna'])],
            'Admin' => ['Admin', ['akses_grup', 'pengguna', 'karyawan', 'gaji_tunjangan', 'kontak'], []],
        ];
    }

    public function test_hak_lihat_per_role(): void
    {
        foreach ($this->matriks() as [$role, $boleh, $tidak]) {
            $u = $this->anggota($this->co, $role);

            foreach ($boleh as $f) {
                $this->assertTrue($this->boleh($u, $f), "{$role} seharusnya boleh melihat {$f}");
            }
            foreach ($tidak as $f) {
                $this->assertFalse($this->boleh($u, $f), "{$role} seharusnya tidak boleh melihat {$f}");
            }
        }
    }

    public function test_owner_melihat_semua_fitur_perusahaannya(): void
    {
        foreach (['akses_grup', 'pengguna', 'desain_cetakan', 'karyawan', 'gaji_tunjangan', 'kontak', 'proses_akhir_bulan', 'jurnal_umum'] as $f) {
            $this->assertTrue($this->boleh($this->owner, $f), "Owner seharusnya boleh melihat {$f}");
        }
    }

    public function test_halaman_terlarang_ditolak_di_backend(): void
    {
        $akuntan = $this->anggota($this->co, 'Akuntan');
        $this->as($akuntan, $this->co)->get(route('web.settings.access-groups.index'))->assertForbidden();
        $this->as($akuntan, $this->co)->get(route('web.settings.users.index'))->assertForbidden();

        $kasir = $this->anggota($this->co, 'Kasir');
        $this->as($kasir, $this->co)->get(route('web.hr.employees.index'))->assertForbidden();
        $this->as($kasir, $this->co)->get(route('web.hr.contacts.index'))->assertForbidden();
        $this->as($kasir, $this->co)->get(route('web.hr.salary-components.index'))->assertForbidden();

        $this->as($this->owner, $this->co)->get(route('web.hr.employees.index'))->assertOk();
        $this->as($this->owner, $this->co)->get(route('web.settings.access-groups.index'))->assertOk();
    }

    public function test_role_bawaan_menawarkan_salin(): void
    {
        $this->as($this->owner, $this->co)->get(route('web.settings.access-groups.edit', $this->roleId('Kasir')))
            ->assertOk()->assertSee('Hanya tampilan')->assertSee('Salin role ini');
    }

    public function test_salinan_role_bawaan_mempertahankan_hanya_miliknya_dan_batas(): void
    {
        $sumber = $this->roleId('Kasir');
        $hak = DB::table('role_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('rp.role_id', $sumber)->get(['p.fitur', 'p.aksi'])->map(fn ($g) => $g->fitur . ':' . $g->aksi)->all();

        $this->as($this->owner, $this->co)->post(route('web.settings.access-groups.store'), [
            'nama' => 'Kasir Cabang', 'salin' => $sumber, 'hak' => $hak,
        ])->assertSessionHasNoErrors();

        $baru = (int) DB::table('roles')->where('company_id', $this->co->id)->where('nama', 'Kasir Cabang')->value('id');
        $this->assertGreaterThan(0, $baru);

        $row = fn (string $fitur, string $aksi) => DB::table('role_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('rp.role_id', $baru)->where('p.fitur', $fitur)->where('p.aksi', $aksi)->first();

        $this->assertSame(1, (int) $row('faktur_penjualan', 'post')->hanya_miliknya);
        $this->assertSame(5.0, (float) $row('khusus', 'ubah_harga_diskon')->nilai_batas);
    }
}
