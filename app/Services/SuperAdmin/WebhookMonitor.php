<?php

namespace App\Services\SuperAdmin;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Pantauan webhook_events: HANYA jumlah dan waktu. Kolom payload dan external_id tidak pernah dipilih. */
class WebhookMonitor
{
    /** @return array{providers:\Illuminate\Support\Collection, per_perusahaan:\Illuminate\Support\Collection} */
    public function summary(int $macetMenit = 10): array
    {
        if (! Schema::hasTable('webhook_events')) {
            return ['providers' => collect(), 'per_perusahaan' => collect()];
        }
        $providers = DB::table('webhook_events')
            ->selectRaw("provider, COUNT(*) AS total, SUM(status_proses = 'failed') AS gagal, SUM(status_proses = 'received') AS tertunda, SUM(status_proses = 'received' AND diterima_pada < ?) AS macet, SUM(signature_valid = 0) AS tanda_tangan_tidak_valid, MAX(diterima_pada) AS terakhir", [now()->subMinutes($macetMenit)])
            ->groupBy('provider')->orderBy('provider')->get();
        $per = DB::table('webhook_events as w')->leftJoin('companies as c', 'c.id', '=', 'w.company_id')
            ->where('w.status_proses', 'failed')->selectRaw('w.company_id, c.nama, COUNT(*) AS gagal')
            ->groupBy('w.company_id', 'c.nama')->orderByDesc('gagal')->limit(10)->get();

        return ['providers' => $providers, 'per_perusahaan' => $per];
    }
}
