<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\PlatformAuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Menu 12: log platform, hanya baca (tidak ada rute ubah/hapus). SA-6d: filter tanggal dan ekspor CSV. */
class AuditController extends Controller
{
    private const MAX_EKSPOR = 50000;

    private function filtered(Request $request)
    {
        $q = PlatformAuditLog::query()->orderByDesc('id');
        if ($a = trim((string) $request->query('aksi'))) {
            $q->where('aksi', 'like', $a . '%');
        }
        if ($s = trim((string) $request->query('q'))) {
            $q->where(fn ($w) => $w->where('target_label', 'like', "%{$s}%")->orWhere('actor_label', 'like', "%{$s}%")->orWhere('alasan', 'like', "%{$s}%"));
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('dari'))) {
            $q->whereDate('created_at', '>=', $request->query('dari'));
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('sampai'))) {
            $q->whereDate('created_at', '<=', $request->query('sampai'));
        }

        return $q;
    }

    public function index(Request $request): View
    {
        return view('superadmin.audit.index', ['rows' => $this->filtered($request)->paginate(50)->withQueryString()]);
    }

    /** Ekspor CSV dengan filter yang sama. Pengeksporan itu sendiri dicatat. Sel diawali = + - @ diberi tanda petik agar tidak dieksekusi spreadsheet. */
    public function export(Request $request): StreamedResponse
    {
        $q = $this->filtered($request)->limit(self::MAX_EKSPOR);
        PlatformAuditLog::record($request->user(), 'audit.export', 'platform', null, 'log audit', 'Ekspor CSV', ['filter' => $request->only('aksi', 'q', 'dari', 'sampai')]);
        $safe = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;

        return response()->streamDownload(function () use ($q, $safe) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['waktu', 'pelaku', 'aksi', 'target_tipe', 'target', 'alasan', 'ip']);
            foreach ($q->cursor() as $l) {
                fputcsv($out, [$l->created_at?->format('Y-m-d H:i:s'), $safe($l->actor_label ?? 'sistem'), $safe($l->aksi), $safe($l->target_type), $safe($l->target_label), $safe($l->alasan), $safe($l->ip)]);
            }
            fclose($out);
        }, 'audit-platform-' . now()->format('Ymd-His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
