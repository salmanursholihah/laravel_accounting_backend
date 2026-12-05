<?php

namespace Tests\Feature\SuperAdmin;

use App\Models\User;
use App\Services\Platform\Export\CompanyExporter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\Feature\Web\Concerns\PanelTestHelpers;

/** SA-12: ekspor satu perusahaan ke berkas di server dan pemulihan lewat artisan. Tanpa DDL di tes. */
class SuperAdminSa12Test extends SuperAdminTestCase
{
    use PanelTestHelpers;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sa12-' . uniqid();
        config(['queue.default' => 'sync', 'platform_ops.company_export.dir' => $this->dir]);
        $this->owner = User::factory()->create(['email' => 'owner@contoh.test', 'password' => 'Rahasia12345'])->fresh();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function ekspor($a, int $cid)
    {
        $this->asAdmin($a)->post(route('sa.exports.store'), ['company_id' => $cid, 'alasan' => 'Arsip permintaan pemilik'])->assertSessionHas('success');

        return DB::table('platform_company_exports')->where('company_id', $cid)->latest('id')->first();
    }

    /** @return array<string,int> jumlah baris milik perusahaan per tabel (yang tidak kosong) */
    private function hitung(int $cid): array
    {
        $x = app(CompanyExporter::class);
        $o = [];
        foreach ($x->tenantTables() as $t) {
            $n = (int) $x->scoped($t, $cid)->count();
            if ($n > 0) {
                $o[$t] = $n;
            }
        }
        ksort($o);

        return $o;
    }

    private function hapusPerusahaan(int $cid): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        // terbalik: role_permissions (anak roles) harus dihapus sebelum roles
        foreach (array_reverse(app(CompanyExporter::class)->tenantTables()) as $t) {
            // audit_logs, journals, journal_lines append-only: trigger MySQL menolak DELETE, barisnya memang tidak bisa dihapus
            if (in_array($t, CompanyExporter::APPEND_ONLY, true)) {
                continue;
            }
            app(CompanyExporter::class)->scoped($t, $cid)->delete();
        }
        DB::table('companies')->where('id', $cid)->delete();
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    public function test_menu_ekspor_ditolak_untuk_tamu_dan_pengguna_tenant(): void
    {
        $this->get('/platform/ekspor-perusahaan')->assertRedirect(route('sa.login'));
        $this->post(route('sa.exports.store'), ['company_id' => 1, 'alasan' => 'coba saja'])->assertRedirect(route('sa.login'));
        $this->actingAs($this->owner, 'web')->get('/platform/ekspor-perusahaan')->assertForbidden();
        $this->actingAs($this->owner, 'web')->post(route('sa.exports.store'), ['company_id' => 1, 'alasan' => 'coba saja'])->assertForbidden();
    }

    public function test_ekspor_wajib_alasan_hanya_data_satu_perusahaan_dan_tercatat_tanpa_data(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $o2 = User::factory()->create(['email' => 'owner2@contoh.test'])->fresh();
        $c2 = $this->company($o2);

        $this->asAdmin($a)->post(route('sa.exports.store'), ['company_id' => $c->id, 'alasan' => ''])->assertSessionHasErrors('alasan');
        $this->assertSame(0, DB::table('platform_company_exports')->count());

        $e = $this->ekspor($a, $c->id);
        $this->assertSame('selesai', $e->status);
        $path = $this->dir . DIRECTORY_SEPARATOR . $e->nama_berkas;
        $this->assertFileExists($path);
        $this->assertSame(hash_file('sha256', $path), $e->checksum);

        $baris = array_map(fn ($l) => json_decode($l, true), array_filter(gzfile($path), fn ($l) => trim($l) !== ''));
        $h = array_shift($baris);
        $this->assertSame($c->id, $h['company_id']);
        $this->assertSame($this->hitung($c->id), array_map('intval', collect($h['tabel'])->sortKeys()->all()));
        $per = [];
        foreach ($baris as $b) {
            $per[$b['t']] = ($per[$b['t']] ?? 0) + 1;
            if (array_key_exists('company_id', $b['r']) && $b['t'] !== 'roles') {
                $this->assertSame($c->id, (int) $b['r']['company_id'], 'baris perusahaan lain ikut terekspor di ' . $b['t']);
            }
        }
        $this->assertSame($c->id, (int) collect($baris)->firstWhere('t', 'companies')['r']['id']);
        $this->assertSame(1, $per['companies']);
        unset($per['companies']);
        ksort($per);
        $tabelHeader = $h['tabel'];
        ksort($tabelHeader);
        $this->assertSame($tabelHeader, $per);
        $this->assertNotSame($c2->id, $c->id);

        $log = \App\Models\PlatformAuditLog::query()->where('aksi', 'company.export')->first();
        $this->assertSame('Arsip permintaan pemilik', $log->alasan);
        $this->assertNull($log->detail_json);
        $this->asAdmin($a)->get(route('sa.exports.index'))->assertOk()->assertSee($e->nama_berkas)->assertDontSee('href="' . $e->nama_berkas);
    }

    public function test_ekspor_ganda_saat_masih_berjalan_ditolak_dan_perusahaan_tak_ada_ditolak(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        DB::table('platform_company_exports')->insert(['company_id' => $c->id, 'status' => 'berjalan', 'created_at' => now(), 'updated_at' => now()]);
        $this->asAdmin($a)->post(route('sa.exports.store'), ['company_id' => $c->id, 'alasan' => 'Coba lagi saja'])->assertSessionHasErrors('form');
        $this->asAdmin($a)->post(route('sa.exports.store'), ['company_id' => 999999, 'alasan' => 'Coba lagi saja'])->assertSessionHasErrors('form');
    }

    public function test_pemulihan_dry_run_menolak_bila_perusahaan_masih_ada_lalu_pulih_penuh_bila_tidak_ada(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $e = $this->ekspor($a, $c->id);
        $sebelum = $this->hitung($c->id);
        $nama = DB::table('companies')->where('id', $c->id)->value('nama');
        $this->assertNotEmpty($sebelum);

        // perusahaan masih ada: ditolak, tidak ada yang berubah
        $this->artisan('platform:company-restore', ['berkas' => $e->nama_berkas, '--alasan' => 'Pemulihan uji', '--jalankan' => true])->assertExitCode(1);
        $this->assertSame($sebelum, $this->hitung($c->id));

        $this->hapusPerusahaan($c->id);
        // yang tersisa hanya baris tabel append-only
        $this->assertSame([], array_diff(array_keys($this->hitung($c->id)), CompanyExporter::APPEND_ONLY));

        // dry-run: lolos tetapi tidak menulis
        $this->artisan('platform:company-restore', ['berkas' => $e->nama_berkas])->assertExitCode(0);
        $this->assertFalse(DB::table('companies')->where('id', $c->id)->exists());
        // sungguhan tanpa alasan: ditolak
        $this->artisan('platform:company-restore', ['berkas' => $e->nama_berkas, '--jalankan' => true])->assertExitCode(1);
        $this->assertFalse(DB::table('companies')->where('id', $c->id)->exists());

        $this->artisan('platform:company-restore', ['berkas' => $e->nama_berkas, '--alasan' => 'Pemulihan uji', '--jalankan' => true])->assertExitCode(0);
        $this->assertSame($sebelum, $this->hitung($c->id));
        $this->assertSame($nama, DB::table('companies')->where('id', $c->id)->value('nama'));
        $log = \App\Models\PlatformAuditLog::query()->where('aksi', 'company.restore')->first();
        $this->assertSame('Pemulihan uji', $log->alasan);
        $this->assertSame('artisan', $log->detail_json['via']);

        // sudah ada lagi: pemulihan kedua ditolak
        $this->artisan('platform:company-restore', ['berkas' => $e->nama_berkas, '--alasan' => 'Pemulihan uji', '--jalankan' => true])->assertExitCode(1);
        $this->assertSame($sebelum, $this->hitung($c->id));
    }

    public function test_pemulihan_menolak_berkas_rusak_tak_tercatat_dan_di_luar_folder(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $e = $this->ekspor($a, $c->id);
        $this->hapusPerusahaan($c->id);

        $this->artisan('platform:company-restore', ['berkas' => 'tidak-ada.ndjson.gz'])->assertExitCode(1);
        $this->artisan('platform:company-restore', ['berkas' => '../../../../etc/passwd'])->assertExitCode(1);
        file_put_contents($this->dir . DIRECTORY_SEPARATOR . 'liar.ndjson.gz', 'x');
        $this->artisan('platform:company-restore', ['berkas' => 'liar.ndjson.gz'])->assertExitCode(1);

        file_put_contents($this->dir . DIRECTORY_SEPARATOR . $e->nama_berkas, 'x', FILE_APPEND);
        $this->artisan('platform:company-restore', ['berkas' => $e->nama_berkas, '--alasan' => 'Pemulihan uji', '--jalankan' => true])->assertExitCode(1);
        $this->assertFalse(DB::table('companies')->where('id', $c->id)->exists());
    }

    public function test_pemulihan_gagal_bila_pengguna_anggota_tidak_ada(): void
    {
        [$a] = $this->duaAdmin();
        $o2 = User::factory()->create(['email' => 'pemilik-hilang@contoh.test'])->fresh();
        $c = $this->company($o2);
        $e = $this->ekspor($a, $c->id);
        $this->hapusPerusahaan($c->id);
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        DB::table('users')->where('id', $o2->id)->delete();
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        $this->artisan('platform:company-restore', ['berkas' => $e->nama_berkas, '--alasan' => 'Pemulihan uji', '--jalankan' => true])->assertExitCode(1);
        $this->assertFalse(DB::table('companies')->where('id', $c->id)->exists());
    }

    public function test_prune_menghapus_berkas_lama_saja(): void
    {
        [$a] = $this->duaAdmin();
        $c = $this->company();
        $baru = $this->ekspor($a, $c->id);
        is_dir($this->dir) || mkdir($this->dir, 0700, true);
        file_put_contents($this->dir . '/lama.ndjson.gz', 'x');
        $id = (int) DB::table('platform_company_exports')->insertGetId([
            'company_id' => $c->id, 'status' => 'selesai', 'nama_berkas' => 'lama.ndjson.gz', 'selesai' => now()->subDays(30), 'created_at' => now()->subDays(30), 'updated_at' => now()->subDays(30),
        ]);

        $this->artisan('platform:export-prune')->assertSuccessful();
        $this->assertFileDoesNotExist($this->dir . '/lama.ndjson.gz');
        $this->assertSame('dihapus', DB::table('platform_company_exports')->where('id', $id)->value('status'));
        $this->assertFileExists($this->dir . DIRECTORY_SEPARATOR . $baru->nama_berkas);
        $this->assertSame('selesai', DB::table('platform_company_exports')->where('id', $baru->id)->value('status'));
    }

    public function test_tidak_ada_rute_unduh_atau_pemulihan_lewat_web(): void
    {
        foreach (app('router')->getRoutes() as $r) {
            if (str_contains($r->uri(), 'ekspor-perusahaan')) {
                $this->assertContains($r->methods()[0], ['GET', 'POST']);
                $this->assertDoesNotMatchRegularExpression('/unduh|download|pulihkan|restore/i', $r->uri());
            }
        }
        $this->assertCount(2, array_filter(iterator_to_array(app('router')->getRoutes()), fn ($r) => str_contains($r->uri(), 'ekspor-perusahaan')));
    }
}
