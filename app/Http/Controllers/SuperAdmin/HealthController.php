<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Models\PlatformAuditLog;
use App\Services\Platform\Integrity\IntegrityChecker;
use App\Services\Platform\Integrity\IntegrityRunner;
use App\Services\Platform\Maintenance\MaintenanceService;
use App\Services\SuperAdmin\HealthService;
use App\Services\SuperAdmin\WebhookMonitor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Menu 9: kesehatan sistem. Hanya metadata dan jumlah; tidak ada data keuangan tenant. */
class HealthController extends SaController
{
    public function index(HealthService $h, IntegrityRunner $ir, MaintenanceService $m, WebhookMonitor $wm): View
    {
        $run = $ir->latest();
        $findings = $run ? DB::table('platform_integrity_findings as f')->leftJoin('companies as c', 'c.id', '=', 'f.company_id')->where('f.run_id', $run->id)
            ->orderByDesc('f.jumlah')->limit(50)->get(['c.nama', 'f.cek', 'f.jumlah']) : collect();

        return view('superadmin.health.index', [
            'queue' => $h->queue(), 'failed' => $h->failedJobs(), 'recalc' => $h->recalcBacklog(), 'run' => $run, 'findings' => $findings,
            'runtime' => $h->runtime(), 'checks' => IntegrityChecker::CHECKS, 'maint' => $m->state(true), 'webhook' => $wm->summary(),
        ]);
    }

    public function runIntegrity(Request $r, IntegrityRunner $ir): RedirectResponse
    {
        $reason = $this->reason($r);

        return $this->act(function () use ($r, $ir, $reason) {
            $id = $ir->run('manual', $r->user()->getKey());
            PlatformAuditLog::record($r->user(), 'integrity.run', 'platform', null, 'pemeriksaan integritas', $reason, ['run_id' => $id]);
        }, 'Pemeriksaan integritas selesai.');
    }

    public function retryJob(Request $r, string $uuid, HealthService $h): RedirectResponse
    {
        $reason = $this->reason($r);

        return $this->act(fn () => $h->retryFailed($r->user(), $uuid, $reason), 'Job dikirim ulang ke antrean.');
    }

    public function forgetJob(Request $r, string $uuid, HealthService $h): RedirectResponse
    {
        $reason = $this->reason($r);

        return $this->act(fn () => $h->forgetFailed($r->user(), $uuid, $reason), 'Job gagal dihapus dari daftar.');
    }

    public function runRecalc(Request $r, int $companyId, HealthService $h): RedirectResponse
    {
        $reason = $this->reason($r);

        return $this->act(fn () => $h->runRecalc($r->user(), $companyId, $reason), 'Hitung ulang HPP dijalankan; muat ulang untuk melihat sisa antrean.');
    }

    public function enableMaintenance(Request $r, MaintenanceService $m): RedirectResponse
    {
        $d = $r->validate(['pesan' => ['required', 'string', 'max:300'], 'perkiraan_selesai' => ['nullable', 'date', 'after:now']]);
        $reason = $this->reason($r);

        return $this->act(fn () => $m->enable($r->user(), $d['pesan'], $d['perkiraan_selesai'] ?? null, $reason, $r->boolean('berakhir_otomatis')), 'Mode pemeliharaan AKTIF. Pengguna tenant melihat halaman pemeliharaan.');
    }

    public function disableMaintenance(Request $r, MaintenanceService $m): RedirectResponse
    {
        $reason = $this->reason($r);

        return $this->act(fn () => $m->disable($r->user(), $reason), 'Mode pemeliharaan dinonaktifkan.');
    }
}
