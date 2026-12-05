<?php

namespace App\Console\Commands;

use App\Services\Platform\Backup\OffsiteCopier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** SA-9: salin backup yang belum tersalin ke luar server (percobaan ulang). Tanpa id = backup mysqldump sukses terbaru yang salinannya belum sukses. */
class PlatformBackupOffsite extends Command
{
    protected $signature = 'platform:backup-offsite {id? : id baris riwayat backup}';

    protected $description = 'Salin backup lokal ke disk di luar server (PLATFORM_OFFSITE_DISK)';

    public function handle(OffsiteCopier $c): int
    {
        if (! $c->enabled()) {
            $this->line('Salinan luar server tidak aktif (PLATFORM_OFFSITE_DISK kosong).');

            return self::SUCCESS;
        }
        $q = DB::table('platform_backup_runs')->where('status', 'sukses')->where('jenis', 'full')->where('driver', 'mysqldump');
        $run = $this->argument('id') ? $q->where('id', (int) $this->argument('id'))->first()
            : $q->where(fn ($w) => $w->whereNull('salinan_status')->orWhere('salinan_status', '<>', 'sukses'))->orderByDesc('id')->first();
        if (! $run) {
            $this->line('Tidak ada backup yang perlu disalin.');

            return self::SUCCESS;
        }
        $c->copy($run->id);
        $r = DB::table('platform_backup_runs')->where('id', $run->id)->first();
        $this->line("Salinan backup #{$r->id}: {$r->salinan_status}" . ($r->salinan_pesan ? " - {$r->salinan_pesan}" : ''));

        return $r->salinan_status === 'sukses' ? self::SUCCESS : self::FAILURE;
    }
}
