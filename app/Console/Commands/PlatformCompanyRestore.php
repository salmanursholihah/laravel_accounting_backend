<?php

namespace App\Console\Commands;

use App\Services\Platform\Export\CompanyRestorer;
use DomainException;
use Illuminate\Console\Command;

/** SA-12: pulihkan satu perusahaan dari berkas ekspor. Tanpa --jalankan hanya memeriksa (dry-run). */
class PlatformCompanyRestore extends Command
{
    protected $signature = 'platform:company-restore {berkas : nama berkas di folder ekspor server} {--alasan= : wajib untuk --jalankan} {--jalankan : benar-benar menulis ke database}';

    protected $description = 'Pulihkan satu perusahaan dari berkas ekspor (hanya bila perusahaan itu tidak ada di database)';

    public function handle(CompanyRestorer $r): int
    {
        try {
            $h = $r->restore((string) $this->argument('berkas'), (bool) $this->option('jalankan'), $this->option('alasan'));
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->line(($h['dry'] ? 'Pemeriksaan lolos (belum ditulis). ' : 'Pemulihan selesai. ') . "Perusahaan: {$h['company']}; {$h['tabel']} tabel, {$h['baris']} baris.");
        if ($h['dry']) {
            $this->line('Tambahkan --jalankan --alasan="..." untuk memulihkan sungguhan.');
        }

        return self::SUCCESS;
    }
}
