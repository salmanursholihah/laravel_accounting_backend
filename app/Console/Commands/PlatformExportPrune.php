<?php

namespace App\Console\Commands;

use App\Services\Platform\Export\CompanyExporter;
use Illuminate\Console\Command;

/** SA-12: hapus berkas ekspor perusahaan yang melewati batas simpan (data keuangan tidak boleh menumpuk di server). */
class PlatformExportPrune extends Command
{
    protected $signature = 'platform:export-prune';

    protected $description = 'Hapus berkas ekspor perusahaan yang melewati batas simpan';

    public function handle(CompanyExporter $x): int
    {
        $this->line('Berkas ekspor dihapus: ' . $x->prune());

        return self::SUCCESS;
    }
}
