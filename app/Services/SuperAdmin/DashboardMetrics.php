<?php

namespace App\Services\SuperAdmin;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hanya metadata dan angka agregat (jumlah baris, status). TIDAK ADA nilai uang, isi jurnal, faktur, atau laporan.
 * Bagian yang datanya belum ada (paket/kuota, backup, pemeriksaan integritas, pengumuman) mengembalikan null: tampil sebagai placeholder.
 */
class DashboardMetrics
{
    public function summary(): array
    {
        $status = Company::query()->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');

        return [
            'perusahaan' => ['active' => (int) ($status['active'] ?? 0), 'suspended' => (int) ($status['suspended'] ?? 0), 'closed' => (int) ($status['closed'] ?? 0)],
            'pengguna' => User::query()->where('is_admin_platform', false)->count(),
            'pendaftar_30_hari' => Company::query()->where('created_at', '>=', now()->subDays(30))->count(),
            'super_admin_aktif' => app(AdminAccountService::class)->activeCount(),
            'job_gagal' => Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : null,
            'antrean_macet' => $this->stuckJobs(),
            // Belum ada datanya: paket/kuota sudah (SA-2); dilengkapi SA-3 (pengumuman), SA-4 (backup, integritas)
            'mendekati_kuota' => app(\App\Services\Platform\Plans\QuotaService::class)->nearLimit(), 'backup_terakhir' => $this->lastBackup(), 'integritas_malam' => $this->lastIntegrity(), 'pengumuman_aktif' => app(\App\Services\Platform\Comms\AnnouncementService::class)->activeCount(), // SA-3
        ];
    }

    private function lastBackup(): ?string
    {
        if (! Schema::hasTable('platform_backup_runs')) {
            return null;
        }
        $b = app(\App\Services\Platform\Backup\BackupManager::class)->lastSuccess();

        return $b ? \Illuminate\Support\Carbon::parse($b->selesai)->format('d/m/Y H:i') . ' (' . $b->jenis . ', ' . $b->driver . ')' : null;
    }

    private function lastIntegrity(): ?string
    {
        if (! Schema::hasTable('platform_integrity_runs')) {
            return null;
        }
        $r = app(\App\Services\Platform\Integrity\IntegrityRunner::class)->latest();

        return $r ? \Illuminate\Support\Carbon::parse($r->mulai)->format('d/m/Y H:i') . ': ' . ($r->status === 'ok' ? 'bersih' : $r->total_temuan . ' temuan') : null;
    }

    /** Job di tabel `jobs` yang tersedia sejak lebih dari 30 menit tetapi belum diproses. Null bila antrean bukan database. */
    private function stuckJobs(): ?int
    {
        if (config('queue.default') !== 'database' || ! Schema::hasTable('jobs')) {
            return null;
        }

        return DB::table('jobs')->where('available_at', '<', now()->subMinutes(30)->timestamp)->count();
    }

    /** Agregat satu perusahaan: jumlah anggota, jumlah jurnal (proksi transaksi), jumlah baris inti (proksi ukuran data). */
    public function companyAggregate(Company $c): array
    {
        $count = fn (string $t) => Schema::hasTable($t) && Schema::hasColumn($t, 'company_id') ? DB::table($t)->where('company_id', $c->getKey())->count() : 0;

        return [
            'anggota' => DB::table('company_users')->where('company_id', $c->getKey())->where('status', 'active')->count(),
            'transaksi' => $count('journals'),
            'baris_data' => $count('journals') + $count('journal_lines') + $count('stock_ledger'),
        ];
    }
}
