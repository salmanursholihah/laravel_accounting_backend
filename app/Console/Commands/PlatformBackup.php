<?php

namespace App\Console\Commands;

use App\Services\Platform\Backup\BackupManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PlatformBackup extends Command
{
    protected $signature = 'platform:backup {jenis=full : full|binlog}';

    protected $description = 'Jalankan backup lewat driver terpasang dan catat hasilnya';

    public function handle(BackupManager $m): int
    {
        $r = DB::table('platform_backup_runs')->where('id', $m->run((string) $this->argument('jenis')))->first();
        $this->line("Backup {$r->jenis} ({$r->driver}): {$r->status}" . ($r->pesan ? " - {$r->pesan}" : ''));
        if ($r->status !== 'sukses') {
            return self::FAILURE;
        }
        // SA-9: salin ke luar server bila diaktifkan; kegagalan salinan membuat perintah berstatus gagal agar terlihat di cron
        $copier = app(\App\Services\Platform\Backup\OffsiteCopier::class);
        if ($copier->enabled() && $copier->eligible($r)) {
            $copier->copy($r->id);
            $r = DB::table('platform_backup_runs')->where('id', $r->id)->first();
            $this->line("Salinan luar server: {$r->salinan_status}" . ($r->salinan_pesan ? " - {$r->salinan_pesan}" : ''));

            return $r->salinan_status === 'sukses' ? self::SUCCESS : self::FAILURE;
        }

        return self::SUCCESS;
    }
}
