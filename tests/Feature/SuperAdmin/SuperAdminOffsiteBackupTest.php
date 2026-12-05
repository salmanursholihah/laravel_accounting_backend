<?php

namespace Tests\Feature\SuperAdmin;

use App\Services\Platform\Backup\BackupManager;
use App\Services\Platform\Backup\BackupWarnings;
use App\Services\Platform\Backup\MysqldumpBackupDriver;
use App\Services\Platform\Backup\OffsiteCopier;
use App\Services\Platform\Backup\RestoreVerifier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** SA-9: salinan ke luar server (disk palsu lewat Storage::fake) dan uji restore sungguhan (klien mysql diganti di tes). */
class SuperAdminOffsiteBackupTest extends SuperAdminTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/sa9-' . uniqid();
        Storage::fake('offsite');
        config(['queue.default' => 'sync']);
        config(['platform_ops.backup_driver' => 'mysqldump', 'platform_ops.backup_dir' => $this->dir, 'platform_ops.backup_keep' => 20,
            'platform_ops.offsite.disk' => 'offsite', 'platform_ops.offsite.prefix' => 'platform-backups', 'platform_ops.offsite.keep' => 2,
            'filesystems.disks.offsite.secret' => 'RAHASIA-DISK-123']);
        $this->app->bind(MysqldumpBackupDriver::class, fn () => new class extends MysqldumpBackupDriver {
            protected function dump(string $file): void
            {
                file_put_contents($file, "-- MySQL dump\nCREATE TABLE `a` (id int);\nCREATE TABLE `b` (id int);\n-- Dump completed on 2026-12-02\n");
            }
        });
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function backup(): object
    {
        $id = app(BackupManager::class)->run('full', null);

        return DB::table('platform_backup_runs')->where('id', $id)->first();
    }

    private function row(int $id): object
    {
        return DB::table('platform_backup_runs')->where('id', $id)->first();
    }

    public function test_salinan_sukses_diverifikasi_dan_dicatat(): void
    {
        $b = $this->backup();
        app(OffsiteCopier::class)->copy($b->id);
        $r = $this->row($b->id);
        $remote = 'platform-backups/' . basename($b->lokasi_label);
        $this->assertSame('sukses', $r->salinan_status);
        $this->assertSame('offsite:' . $remote, $r->salinan_label);
        Storage::disk('offsite')->assertExists($remote);
        Storage::disk('offsite')->assertExists($remote . '.sha256');
        $this->assertSame((int) filesize($this->dir . '/' . basename($b->lokasi_label)), Storage::disk('offsite')->size($remote));
        $this->assertStringContainsString($b->checksum, Storage::disk('offsite')->get($remote . '.sha256'));
    }

    public function test_tanpa_disk_tujuan_tidak_ada_yang_dikirim(): void
    {
        config(['platform_ops.offsite.disk' => null]);
        $b = $this->backup();
        app(OffsiteCopier::class)->copy($b->id);
        $this->assertNull($this->row($b->id)->salinan_status);
        $this->assertSame([], Storage::disk('offsite')->allFiles());
    }

    public function test_berkas_lokal_rusak_tidak_dikirim(): void
    {
        $b = $this->backup();
        file_put_contents($this->dir . '/' . basename($b->lokasi_label), 'rusak');
        app(OffsiteCopier::class)->copy($b->id);
        $r = $this->row($b->id);
        $this->assertSame('gagal', $r->salinan_status);
        $this->assertStringContainsString('Checksum', $r->salinan_pesan);
        $this->assertSame([], Storage::disk('offsite')->allFiles());
        $this->assertSame('sukses', $r->status); // backup lokal tetap sah
    }

    public function test_galat_disk_disamarkan_dan_tidak_menggagalkan_backup(): void
    {
        $b = $this->backup();
        $this->app->bind(OffsiteCopier::class, fn () => new class extends OffsiteCopier {
            protected function disk(): \Illuminate\Contracts\Filesystem\Filesystem
            {
                throw new \RuntimeException('akses ditolak untuk kunci RAHASIA-DISK-123');
            }
        });
        app(OffsiteCopier::class)->copy($b->id);
        $r = $this->row($b->id);
        $this->assertSame('gagal', $r->salinan_status);
        $this->assertStringNotContainsString('RAHASIA-DISK-123', $r->salinan_pesan);
        $this->assertStringContainsString('***', $r->salinan_pesan);
        $this->assertSame('sukses', $r->status);
    }

    public function test_retensi_di_tujuan_hanya_menghapus_berkas_dump_lama(): void
    {
        $fs = Storage::disk('offsite');
        foreach (['20240101-000000-aaaaaa', '20240102-000000-bbbbbb', '20240103-000000-cccccc'] as $n) {
            $fs->put("platform-backups/dump-$n.sql.gz", 'x');
            $fs->put("platform-backups/dump-$n.sql.gz.sha256", 'x');
        }
        $fs->put('platform-backups/catatan.txt', 'jangan hapus');
        $b = $this->backup();
        app(OffsiteCopier::class)->copy($b->id);
        $dumps = array_values(array_filter($fs->files('platform-backups'), fn ($f) => str_ends_with($f, '.sql.gz')));
        $this->assertCount(2, $dumps);
        $fs->assertExists('platform-backups/' . basename($b->lokasi_label));
        $fs->assertMissing('platform-backups/dump-20240101-000000-aaaaaa.sql.gz');
        $fs->assertMissing('platform-backups/dump-20240101-000000-aaaaaa.sql.gz.sha256');
        $fs->assertExists('platform-backups/catatan.txt');
    }

    public function test_perintah_backup_dan_ulang_salin(): void
    {
        $this->artisan('platform:backup full')->assertSuccessful();
        $id = (int) DB::table('platform_backup_runs')->max('id');
        $this->assertSame('sukses', $this->row($id)->salinan_status);

        DB::table('platform_backup_runs')->where('id', $id)->update(['salinan_status' => 'gagal', 'salinan_pesan' => 'x']);
        Storage::disk('offsite')->deleteDirectory('platform-backups');
        $this->artisan('platform:backup-offsite')->assertSuccessful();
        $this->assertSame('sukses', $this->row($id)->salinan_status);
        Storage::disk('offsite')->assertExists('platform-backups/' . basename($this->row($id)->lokasi_label));
    }

    public function test_peringatan_salinan_gagal_usang_dan_restore(): void
    {
        $w = app(BackupWarnings::class);
        $b = $this->backup();
        $this->assertSame(['salinan_belum_ada'], array_column($w->list(), 'kode'));

        app(OffsiteCopier::class)->copy($b->id);
        $this->assertSame([], $w->list());

        DB::table('platform_backup_runs')->where('id', $b->id)->update(['salinan_pada' => now()->subHours(60)]);
        $this->assertSame(['salinan_usang'], array_column($w->list(), 'kode'));

        DB::table('platform_backup_runs')->where('id', $b->id)->update(['salinan_status' => 'gagal', 'salinan_pada' => now()]);
        $this->assertContains('salinan_gagal', array_column($w->list(), 'kode'));

        config(['platform_ops.restore_test.real' => true]);
        $this->assertContains('restore_belum_pernah', array_column($w->list(), 'kode'));

        config(['platform_ops.backup_driver' => 'fake']);
        $this->assertSame([], $w->list()); // mode uji tidak berisik
    }

    public function test_halaman_menampilkan_status_dan_tombol_salin_ulang(): void
    {
        [$a] = $this->duaAdmin();
        $b = $this->backup();
        DB::table('platform_backup_runs')->where('id', $b->id)->update(['salinan_status' => 'gagal', 'salinan_pesan' => 'Unggah ke disk tujuan ditolak.', 'salinan_pada' => now()]);
        $this->asAdmin($a)->get(route('sa.data.index'))->assertOk()->assertSee('Salin ke luar server')->assertSee('GAGAL')->assertSee('Unggah ke disk tujuan ditolak.');

        $this->asAdmin($a)->post(route('sa.data.backup.offsite', $b->id), [])->assertSessionHasErrors('alasan');
        $this->asAdmin($a)->post(route('sa.data.backup.offsite', $b->id), ['alasan' => 'coba salin ulang'])->assertSessionHas('success');
        $this->assertSame('sukses', $this->row($b->id)->salinan_status);
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'backup.offsite', 'target_id' => $b->id]);
    }

    public function test_salin_ditolak_bila_fitur_mati_atau_backup_eksternal(): void
    {
        [$a] = $this->duaAdmin();
        $ext = app(BackupManager::class)->recordExternal('full', 1048576, 'snapshot-disk', null, null);
        $this->asAdmin($a)->post(route('sa.data.backup.offsite', $ext), ['alasan' => 'coba salin'])->assertSessionHasErrors('form');
        config(['platform_ops.offsite.disk' => null]);
        $b = $this->backup();
        $this->asAdmin($a)->post(route('sa.data.backup.offsite', $b->id), ['alasan' => 'coba salin'])->assertSessionHasErrors('form');
    }

    // ---- uji restore sungguhan ----

    /** Klien mysql palsa: mencatat SQL dan menjawab sesuai skenario. */
    private function fakeVerifier(array $o = []): RestoreVerifier
    {
        $v = new class extends RestoreVerifier {
            public array $calls = [];

            public string $imported = '';

            public array $o = [];

            protected function runMysql(array $extra, ?iterable $input = null, float $timeout = 120): array
            {
                $sql = (string) ($extra[array_search('-e', $extra, true) + 1] ?? '');
                $this->calls[] = $sql !== '' ? $sql : 'IMPOR';
                if ($input !== null) {
                    foreach ($input as $l) {
                        $this->imported .= $l;
                    }

                    return ($this->o['impor_gagal'] ?? false) ? ['code' => 1, 'out' => '', 'err' => "ERROR 1064 (42000) at line 3: You have an error near 'rahasia-tenant'"] : ['code' => 0, 'out' => '', 'err' => ''];
                }
                if (str_contains($sql, 'information_schema')) {
                    return ['code' => 0, 'out' => ($this->o['tabel'] ?? 2) . "\n", 'err' => ''];
                }
                if (str_contains($sql, '`migrations`')) {
                    return ['code' => 0, 'out' => ($this->o['migrasi'] ?? 7) . "\n", 'err' => ''];
                }

                return ['code' => 0, 'out' => '', 'err' => ''];
            }
        };
        $v->o = $o;

        return $v;
    }

    private function gz(string $sql): string
    {
        @mkdir($this->dir, 0750, true);
        $f = $this->dir . '/dump-uji.sql.gz';
        file_put_contents($f, gzencode($sql));

        return $f;
    }

    private const DUMP = "-- MySQL dump\nSET @@SESSION.SQL_LOG_BIN= 0;\nSET @@GLOBAL.GTID_PURGED=/*!80000 '+'*/ 'x:1-5';\nCREATE TABLE `a` (id int);\nINSERT INTO `a` VALUES (1);\nCREATE TABLE `b` (id int);\n/*!50003 CREATE*/ /*!50017 DEFINER=`root`@`localhost`*/ /*!50003 TRIGGER t BEFORE INSERT ON a FOR EACH ROW SET NEW.id=1 */;\n-- Dump completed on 2026-12-02\n";

    public function test_restore_sungguhan_lolos_membuang_definer_dan_menghapus_database_sementara(): void
    {
        $v = $this->fakeVerifier();
        $r = $v->verify($this->gz(self::DUMP));
        $this->assertTrue($r['ok'], $r['pesan']);
        $this->assertStringContainsString('2 tabel', $r['pesan']);
        $this->assertStringNotContainsString('DEFINER', $v->imported);
        $this->assertStringNotContainsString('GTID_PURGED', $v->imported);
        $this->assertStringNotContainsString('SQL_LOG_BIN', $v->imported);
        $this->assertStringContainsString('TRIGGER t', $v->imported);
        $this->assertMatchesRegularExpression('/^CREATE DATABASE `platform_rt_[a-f0-9]{12}` /', $v->calls[0]);
        $this->assertMatchesRegularExpression('/^DROP DATABASE IF EXISTS `platform_rt_[a-f0-9]{12}`$/', end($v->calls));
    }

    public function test_impor_gagal_tetap_menghapus_database_dan_tidak_membocorkan_isi_galat(): void
    {
        $v = $this->fakeVerifier(['impor_gagal' => true]);
        $r = $v->verify($this->gz(self::DUMP));
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('ERROR 1064 (42000) pada baris 3', $r['pesan']);
        $this->assertStringNotContainsString('rahasia-tenant', $r['pesan']);
        $this->assertStringStartsWith('DROP DATABASE IF EXISTS', end($v->calls));
    }

    public function test_jumlah_tabel_tidak_cocok_dan_migrations_kosong_gagal(): void
    {
        $r = $this->fakeVerifier(['tabel' => 1])->verify($this->gz(self::DUMP));
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('Jumlah tabel tidak cocok', $r['pesan']);
        $r = $this->fakeVerifier(['migrasi' => 0])->verify($this->gz(self::DUMP));
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('migrations kosong', $r['pesan']);
    }

    public function test_manager_menolak_uji_sungguhan_bila_belum_diaktifkan_atau_sedang_berjalan(): void
    {
        $b = $this->backup();
        $m = app(BackupManager::class);
        try {
            $m->restoreTest($b->id, null, true);
            $this->fail('seharusnya ditolak');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('PLATFORM_RESTORE_REAL', $e->getMessage());
        }
        config(['platform_ops.restore_test.real' => true]);
        DB::table('platform_backup_runs')->insert(['jenis' => 'uji_restore', 'driver' => 'mysqldump', 'status' => 'berjalan', 'uji_tipe' => 'sungguhan', 'mulai' => now()]);
        $this->expectException(\DomainException::class);
        $m->restoreTest($b->id, null, true);
    }

    public function test_uji_sungguhan_lewat_manager_dan_halaman(): void
    {
        config(['platform_ops.restore_test.real' => true]);
        $this->app->instance(RestoreVerifier::class, $this->fakeVerifier());
        [$a] = $this->duaAdmin();
        $b = $this->backup();

        $id = app(BackupManager::class)->restoreTest($b->id, null, true);
        $t = $this->row($id);
        $this->assertSame('sukses', $t->status);
        $this->assertSame('sungguhan', $t->uji_tipe);
        $this->assertStringContainsString('Restore sungguhan lolos', $t->pesan);

        $this->asAdmin($a)->get(route('sa.data.index'))->assertOk()->assertSee('Uji restore sungguhan');
        $n = DB::table('platform_backup_runs')->count();
        $this->asAdmin($a)->post(route('sa.data.backup.test', $b->id), ['alasan' => 'uji berkala', 'mode' => 'sungguhan'])->assertSessionHas('success'); // antrean sync di tes
        $this->assertSame($n + 1, DB::table('platform_backup_runs')->count());
        $this->assertDatabaseHas('platform_audit_logs', ['aksi' => 'backup.restore_test_real']);
    }

    public function test_uji_berkas_biasa_tetap_berjalan_dan_perintah_restore_test(): void
    {
        $b = $this->backup();
        $id = app(BackupManager::class)->restoreTest($b->id, null);
        $this->assertSame('sukses', $this->row($id)->status);
        $this->assertSame('berkas', $this->row($id)->uji_tipe);

        $this->artisan('platform:restore-test')->assertFailed(); // fitur belum diaktifkan
        config(['platform_ops.restore_test.real' => true]);
        $this->app->instance(RestoreVerifier::class, $this->fakeVerifier());
        $this->artisan('platform:restore-test')->assertSuccessful();
        $this->assertSame('sungguhan', DB::table('platform_backup_runs')->where('jenis', 'uji_restore')->orderByDesc('id')->value('uji_tipe'));
    }
}
