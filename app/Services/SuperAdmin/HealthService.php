<?php

namespace App\Services\SuperAdmin;

use App\Models\PlatformAuditLog;
use App\Models\User;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Menu 9: kesehatan sistem. Hanya metadata: nama kelas job, jumlah, waktu. Payload job dan pesan galat TIDAK ditampilkan
 * (bisa memuat data tenant); hanya nama kelas job dan kelas exception.
 */
class HealthService
{
    /** SA-6d: versi dan lingkungan. Hanya metadata; tidak ada rahasia (.env, kunci, kata sandi). */
    public function runtime(): array
    {
        try {
            $db = (string) DB::selectOne('select version() as v')->v;
        } catch (\Throwable) {
            $db = 'tidak terbaca';
        }
        try {
            $migrasi = (string) DB::table('migrations')->orderByDesc('id')->value('migration');
        } catch (\Throwable) {
            $migrasi = 'tidak terbaca';
        }

        return [
            'Versi aplikasi' => (string) (config('platform_ops.app_version') ?: 'belum diatur (APP_VERSION)'), 'Laravel' => app()->version(), 'PHP' => PHP_VERSION,
            'Lingkungan' => app()->environment(), 'Database' => $db, 'Migrasi terakhir' => $migrasi, 'Driver email' => (string) config('mail.default'),
        ];
    }

    public function queue(): array
    {
        $db = config('queue.default') === 'database' && Schema::hasTable('jobs');

        return [
            'driver' => (string) config('queue.default'),
            'menunggu' => $db ? DB::table('jobs')->count() : null,
            'macet' => $db ? DB::table('jobs')->where('available_at', '<', now()->subMinutes(30)->timestamp)->count() : null,
            'gagal' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : null,
        ];
    }

    public function failedJobs(int $limit = 50): Collection
    {
        if (! Schema::hasTable('failed_jobs')) {
            return collect();
        }

        return DB::table('failed_jobs')->orderByDesc('id')->limit($limit)->get(['id', 'uuid', 'queue', 'payload', 'exception', 'failed_at'])->map(function ($j) {
            $p = json_decode((string) $j->payload, true);
            $first = strtok((string) $j->exception, "\n") ?: '';

            return (object) ['id' => $j->id, 'uuid' => $j->uuid, 'queue' => $j->queue, 'failed_at' => $j->failed_at,
                'job' => is_array($p) ? (string) ($p['displayName'] ?? 'tidak diketahui') : 'tidak diketahui',
                'galat' => preg_match('/^([A-Za-z0-9_\\\\]+)/', $first, $m) ? $m[1] : 'galat'];
        });
    }

    public function retryFailed(User $actor, string $uuid, string $reason): void
    {
        $this->assertFailed($uuid);
        Artisan::call('queue:retry', ['id' => [$uuid]]);
        PlatformAuditLog::record($actor, 'queue.retry', 'failed_job', null, $uuid, $reason);
    }

    public function forgetFailed(User $actor, string $uuid, string $reason): void
    {
        $this->assertFailed($uuid);
        Artisan::call('queue:forget', ['id' => $uuid]);
        PlatformAuditLog::record($actor, 'queue.forget', 'failed_job', null, $uuid, $reason);
    }

    private function assertFailed(string $uuid): void
    {
        if (! Schema::hasTable('failed_jobs') || ! DB::table('failed_jobs')->where('uuid', $uuid)->exists()) {
            throw new DomainException('Job gagal tidak ditemukan (mungkin sudah dicoba ulang atau dihapus).');
        }
    }

    /** Penanda hitung ulang HPP per perusahaan: jumlah, tertua, macet (penanda lebih lama dari batas), percobaan gagal 24 jam. Tanpa nama barang/gudang. */
    public function recalcBacklog(): Collection
    {
        if (! Schema::hasTable('stock_balances')) {
            return collect();
        }
        $batas = now()->subMinutes((int) config('platform_ops.recalc_stuck_minutes', 15));
        $rows = DB::table('stock_balances as b')->join('companies as c', 'c.id', '=', 'b.company_id')->where('b.perlu_hitung_ulang', true)
            ->selectRaw('b.company_id, c.nama, c.public_id, COUNT(*) AS jumlah, MIN(b.hitung_ulang_dari) AS tertua, SUM(b.updated_at < ?) AS macet', [$batas])
            ->groupBy('b.company_id', 'c.nama', 'c.public_id')->orderByDesc('macet')->orderByDesc('jumlah')->limit(50)->get();
        $gagal = Schema::hasTable('stock_recalc_runs')
            ? DB::table('stock_recalc_runs')->where('status', 'gagal')->where('created_at', '>=', now()->subDay())->selectRaw('company_id, COUNT(*) AS n')->groupBy('company_id')->pluck('n', 'company_id')
            : collect();

        return $rows->map(fn ($r) => (object) ['company_id' => (int) $r->company_id, 'nama' => $r->nama, 'jumlah' => (int) $r->jumlah, 'tertua' => $r->tertua, 'macet' => (int) $r->macet, 'gagal_24j' => (int) ($gagal[$r->company_id] ?? 0)]);
    }

    /** Jalankan hitung ulang HPP satu perusahaan sekarang (perintah yang sama dengan penjadwal). */
    public function runRecalc(User $actor, int $companyId, string $reason): int
    {
        $c = DB::table('companies')->where('id', $companyId)->first();
        if (! $c) {
            throw new DomainException('Perusahaan tidak ditemukan.');
        }
        $before = DB::table('stock_balances')->where('company_id', $companyId)->where('perlu_hitung_ulang', true)->count();
        $code = Artisan::call('stock:recalc', ['--company' => $companyId]);
        $after = DB::table('stock_balances')->where('company_id', $companyId)->where('perlu_hitung_ulang', true)->count();
        PlatformAuditLog::record($actor, 'recalc.run', 'company', $companyId, $c->nama, $reason, ['sebelum' => $before, 'sesudah' => $after, 'berhasil' => $code === 0]);

        return $after;
    }
}
