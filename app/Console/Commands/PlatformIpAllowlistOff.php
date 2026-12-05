<?php

namespace App\Console\Commands;

use App\Services\SuperAdmin\AccessSecurityService;
use Illuminate\Console\Command;

/** SA-7: katup darurat bila semua Super Admin terkunci oleh daftar IP. Dijalankan di server. */
class PlatformIpAllowlistOff extends Command
{
    protected $signature = 'platform:ip-allowlist-off';

    protected $description = 'Nonaktifkan daftar IP yang diizinkan untuk /platform (darurat bila terkunci)';

    public function handle(AccessSecurityService $s): int
    {
        $s->disableFromCli();
        $this->info('Daftar IP dinonaktifkan. Atur ulang dari menu Keamanan akses.');

        return self::SUCCESS;
    }
}
