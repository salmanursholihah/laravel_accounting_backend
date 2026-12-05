<?php

namespace App\Console\Commands;

use App\Services\Platform\Backup\BackupManager;
use DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** SA-9: uji restore sungguhan ke database sementara. Tanpa id = backup mysqldump sukses terbaru yang berkasnya masih ada di server. */
class PlatformRestoreTest extends Command
{
    protected $signature = 'platform:restore-test {id? : id baris riwayat backup}';

    protected $description = 'Impor dump backup ke database sementara, verifikasi, lalu hapus';

    public function handle(BackupManager $m): int
    {
        $dir = rtrim((string) config('platform_ops.backup_dir', storage_path('app/backups/platform')), '/\\');
        $q = DB::table('platform_backup_runs')->where('status', 'sukses')->where('jenis', 'full')->where('driver', 'mysqldump')->orderByDesc('id');
        $run = $this->argument('id') ? $q->where('id', (int) $this->argument('id'))->first()
            : $q->limit(10)->get()->first(fn ($r) => is_file($dir . '/' . basename((string) $r->lokasi_label)));
        if (! $run) {
            $this->error('Tidak ada backup mysqldump yang berkasnya masih ada di server.');

            return self::FAILURE;
        }
        try {
            $id = $m->restoreTest($run->id, null, true);
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $r = DB::table('platform_backup_runs')->where('id', $id)->first();
        $this->line("Uji restore sungguhan dari #{$run->id}: {$r->status} - {$r->pesan}");

        return $r->status === 'sukses' ? self::SUCCESS : self::FAILURE;
    }
}
