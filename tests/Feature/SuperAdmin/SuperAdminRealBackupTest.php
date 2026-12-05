<?php

namespace Tests\Feature\SuperAdmin;

use App\Services\Platform\Backup\BackupManager;
use App\Services\Platform\Backup\MysqldumpBackupDriver;
use Illuminate\Support\Facades\DB;

/** SA-6b: driver mysqldump. mysqldump itu sendiri diganti di tes (dump() ditimpa); sisanya (gzip, checksum, uji, rotasi) nyata. */
class SuperAdminRealBackupTest extends SuperAdminTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/sa6b-' . uniqid();
        config(['platform_ops.backup_driver' => 'mysqldump', 'platform_ops.backup_dir' => $this->dir, 'platform_ops.backup_keep' => 2]);
        $this->app->bind(MysqldumpBackupDriver::class, fn () => new class extends MysqldumpBackupDriver {
            public static bool $gagal = false;

            protected function dump(string $file): void
            {
                if (self::$gagal) {
                    throw new \RuntimeException('mysqldump gagal: akses ditolak');
                }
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

    private function run1(): object
    {
        $id = app(BackupManager::class)->run('full', null);

        return DB::table('platform_backup_runs')->where('id', $id)->first();
    }

    public function test_backup_sungguhan_membuat_berkas_gzip_dengan_checksum(): void
    {
        $r = $this->run1();
        $this->assertSame('sukses', $r->status);
        $this->assertSame('mysqldump', $r->driver);
        $file = $this->dir . '/' . basename($r->lokasi_label);
        $this->assertFileExists($file);
        $this->assertSame(hash_file('sha256', $file), $r->checksum);
        $this->assertStringContainsString('CREATE TABLE', gzdecode(file_get_contents($file)));
        $this->assertStringNotContainsString($this->dir, (string) $r->lokasi_label); // label tanpa path absolut
    }

    public function test_uji_restore_lolos_lalu_gagal_bila_berkas_diubah_atau_hilang(): void
    {
        $r = $this->run1();
        $m = app(BackupManager::class);
        $t = DB::table('platform_backup_runs')->where('id', $m->restoreTest($r->id, null))->first();
        $this->assertSame('sukses', $t->status);
        $this->assertStringContainsString('2 tabel', $t->pesan);

        $file = $this->dir . '/' . basename($r->lokasi_label);
        file_put_contents($file, 'rusak');
        $this->assertSame('gagal', DB::table('platform_backup_runs')->where('id', $m->restoreTest($r->id, null))->value('status'));
        unlink($file);
        $this->assertStringContainsString('tidak ditemukan', (string) DB::table('platform_backup_runs')->where('id', $m->restoreTest($r->id, null))->value('pesan'));
    }

    public function test_dump_terpotong_ditolak_uji_restore(): void
    {
        $d = new class extends MysqldumpBackupDriver {
            protected function dir(): string
            {
                return config('platform_ops.backup_dir');
            }
        };
        @mkdir($this->dir, 0750, true);
        $f = $this->dir . '/dump-potong.sql.gz';
        file_put_contents($f, gzencode("CREATE TABLE `a` (id int);\nINSERT INTO a VALUES (1);\n"));
        $r = $d->restoreTest('storage/app/backups/platform/dump-potong.sql.gz', hash_file('sha256', $f));
        $this->assertFalse($r['ok']);
        $this->assertStringContainsString('terpotong', $r['pesan']);
    }

    public function test_gagal_dump_dicatat_tanpa_berkas_sisa(): void
    {
        $cls = get_class(app(MysqldumpBackupDriver::class));
        $cls::$gagal = true;
        $r = $this->run1();
        $cls::$gagal = false;
        $this->assertSame('gagal', $r->status);
        $this->assertStringContainsString('akses ditolak', $r->pesan);
        $this->assertSame([], glob($this->dir . '/*') ?: []);
    }

    public function test_rotasi_menyisakan_berkas_terbaru_dan_binlog_ditolak(): void
    {
        foreach (range(1, 3) as $i) {
            $this->run1();
            usleep(1100000); // nama berkas memuat detik
        }
        $this->assertCount(2, glob($this->dir . '/dump-*.sql.gz'));
        $id = app(BackupManager::class)->run('binlog', null);
        $this->assertSame('gagal', DB::table('platform_backup_runs')->where('id', $id)->value('status'));
    }

    public function test_halaman_data_menjelaskan_driver_sungguhan(): void
    {
        [$a] = $this->duaAdmin();
        $this->asAdmin($a)->get(route('sa.data.index'))->assertOk()->assertSee('Driver backup = mysqldump')->assertDontSee('Driver backup = fake')->assertDontSee('<option value="binlog">', false);
    }
}
