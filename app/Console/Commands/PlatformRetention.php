<?php

namespace App\Console\Commands;

use App\Services\SuperAdmin\DataGovernanceService;
use Illuminate\Console\Command;

class PlatformRetention extends Command
{
    protected $signature = 'platform:retention';

    protected $description = 'Hapus data operasional yang melewati batas retensi (bukan log audit/dokumen tenant)';

    public function handle(DataGovernanceService $g): int
    {
        foreach ($g->purge() as $k => $n) {
            $this->line("$k: $n baris dihapus");
        }

        return self::SUCCESS;
    }
}
