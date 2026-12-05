<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Jobs\Platform\CopyBackupOffsite;
use App\Jobs\Platform\RunRestoreTest;
use App\Services\Platform\Backup\BackupManager;
use App\Services\Platform\Backup\BackupWarnings;
use App\Services\Platform\Backup\OffsiteCopier;
use App\Services\Platform\Backup\RestoreVerifier;
use App\Services\SuperAdmin\DataGovernanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Menu 10: backup & data (riwayat backup, uji restore, permintaan data pribadi UU PDP, retensi). */
class DataController extends SaController
{
    public function index(BackupManager $b, DataGovernanceService $g): View
    {
        $last = $b->lastSuccess();

        return view('superadmin.data.index', [
            'runs' => DB::table('platform_backup_runs')->orderByDesc('id')->limit(30)->get(), 'last' => $last, 'lastTest' => $b->lastRestoreTest(),
            'fake' => $b->isFake(), 'driver' => (string) config('platform_ops.backup_driver'),
            'offsiteOn' => app(OffsiteCopier::class)->enabled(), 'offsiteDisk' => app(OffsiteCopier::class)->diskName(), 'realTestOn' => app(RestoreVerifier::class)->enabled(),
            'lastRealTest' => $b->lastRealRestoreTest(), 'warnings' => app(BackupWarnings::class)->list(),
            'stale' => ! $last || now()->diffInHours($last->selesai) > (int) config('platform_ops.backup_stale_hours', 26),
            'requests' => DB::table('platform_data_requests')->orderByRaw("status = 'diterima' DESC")->orderBy('batas_waktu')->limit(50)->get(),
            'policies' => $g->policies(),
        ]);
    }

    public function backup(Request $r, BackupManager $b): RedirectResponse
    {
        $d = $r->validate(['jenis' => ['required', 'in:full,binlog']]);
        $reason = $this->reason($r);

        return $this->act(function () use ($r, $b, $d, $reason) {
            $id = $b->run($d['jenis'], $r->user()->getKey());
            \App\Models\PlatformAuditLog::record($r->user(), 'backup.run', 'backup', $id, $d['jenis'], $reason);
            if ($d['jenis'] === 'full') {
                CopyBackupOffsite::dispatch($id); // SA-9: tidak berbuat apa-apa bila salinan luar server tidak aktif atau backup belum sukses
            }
        }, 'Backup dicatat; lihat statusnya di riwayat.');
    }

    public function external(Request $r, BackupManager $b): RedirectResponse
    {
        $d = $r->validate(['jenis' => ['required', 'in:full,binlog,manual'], 'ukuran_mb' => ['required', 'integer', 'min:0', 'max:100000000'], 'lokasi_label' => ['required', 'string', 'max:190'], 'checksum' => ['nullable', 'string', 'max:80']]);
        $reason = $this->reason($r);

        return $this->act(function () use ($r, $b, $d, $reason) {
            $id = $b->recordExternal($d['jenis'], (int) $d['ukuran_mb'] * 1048576, $d['lokasi_label'], $d['checksum'] ?? null, $r->user()->getKey());
            \App\Models\PlatformAuditLog::record($r->user(), 'backup.external', 'backup', $id, $d['jenis'], $reason);
        }, 'Backup eksternal dicatat.');
    }

    public function restoreTest(Request $r, int $id, BackupManager $b): RedirectResponse
    {
        $reason = $this->reason($r);
        $real = $r->input('mode') === 'sungguhan';

        if ($real) {
            // Uji sungguhan berjalan di antrean (impor dump bisa lama); syarat divalidasi dulu supaya galatnya tampil di sini.
            return $this->act(function () use ($r, $id, $b, $reason) {
                $b->sourceFor($id, true);
                \App\Models\PlatformAuditLog::record($r->user(), 'backup.restore_test_real', 'backup', $id, 'uji sungguhan dari #' . $id, $reason);
                RunRestoreTest::dispatch($id, $r->user()->getKey());
            }, 'Uji restore sungguhan dijadwalkan; hasilnya muncul di riwayat.');
        }

        return $this->act(function () use ($r, $id, $b, $reason) {
            $tid = $b->restoreTest($id, $r->user()->getKey());
            \App\Models\PlatformAuditLog::record($r->user(), 'backup.restore_test', 'backup', $tid, 'uji dari #' . $id, $reason);
        }, 'Uji restore dicatat.');
    }

    /** SA-9: salin (ulang) satu backup ke luar server. */
    public function offsite(Request $r, int $id, OffsiteCopier $c): RedirectResponse
    {
        $reason = $this->reason($r);

        return $this->act(function () use ($r, $id, $c, $reason) {
            if (! $c->enabled()) {
                throw new \DomainException('Salinan luar server belum diaktifkan (PLATFORM_OFFSITE_DISK di .env).');
            }
            $run = \Illuminate\Support\Facades\DB::table('platform_backup_runs')->where('id', $id)->first();
            if (! $c->eligible($run)) {
                throw new \DomainException('Hanya backup full driver mysqldump yang sukses yang bisa disalin.');
            }
            \App\Models\PlatformAuditLog::record($r->user(), 'backup.offsite', 'backup', $id, 'salin ke ' . $c->diskName(), $reason);
            CopyBackupOffsite::dispatch($id);
        }, 'Penyalinan ke luar server dijadwalkan; lihat statusnya di riwayat.');
    }

    public function openRequest(Request $r, DataGovernanceService $g): RedirectResponse
    {
        $d = $r->validate(['email' => ['required', 'email', 'max:190'], 'jenis' => ['required', 'in:hapus,ekspor']]);

        return $this->act(fn () => $g->open($r->user(), $d['email'], $d['jenis']), 'Permintaan dicatat.');
    }

    public function anonymize(Request $r, int $id, DataGovernanceService $g): RedirectResponse
    {
        $reason = $this->reason($r);

        return $this->act(fn () => $g->anonymize($r->user(), $id, $reason), 'Akun dianonimkan. Dokumen keuangan tetap dipertahankan.');
    }

    public function reject(Request $r, int $id, DataGovernanceService $g): RedirectResponse
    {
        $reason = $this->reason($r);

        return $this->act(fn () => $g->reject($r->user(), $id, $reason), 'Permintaan ditolak dan dicatat.');
    }

    public function export(Request $r, int $id, DataGovernanceService $g)
    {
        $reason = $this->reason($r);
        try {
            $data = $g->export($r->user(), $id, $reason);
        } catch (\DomainException $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return response()->json($data, 200, ['Content-Disposition' => 'attachment; filename="ekspor-data-akun-' . $id . '.json"'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    public function updatePolicy(Request $r, string $kunci, DataGovernanceService $g): RedirectResponse
    {
        $d = $r->validate(['hari' => ['required', 'integer', 'min:7', 'max:3650']]);
        $reason = $this->reason($r);

        return $this->act(fn () => $g->updatePolicy($r->user(), $kunci, (int) $d['hari'], $r->boolean('is_active'), $reason), 'Kebijakan retensi diperbarui.');
    }

    public function runRetention(Request $r, DataGovernanceService $g): RedirectResponse
    {
        $this->reason($r);

        return $this->act(fn () => $g->purge($r->user()), 'Retensi dijalankan.');
    }
}
