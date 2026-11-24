<?php

namespace App\Services\Platform\Audit;

use App\Services\Platform\Tenancy\CurrentCompany;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** UC-09 (Log Aktivitas, juga Log Aktivitas Jurnal dengan entity_type=journal). Keyset pagination. */
class ActivityLogService
{
    public function __construct(private CurrentCompany $current)
    {
    }

    public function search(array $f): array
    {
        $limit = (int) ($f['limit'] ?? 50);

        $rows = DB::table('audit_logs as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->where('a.company_id', $this->current->id())
            ->when($f['user_id'] ?? null, fn ($q, $v) => $q->where('a.user_id', $v))
            ->when($f['entity_type'] ?? null, fn ($q, $v) => $q->where('a.entity_type', $v))
            ->when($f['entity_id'] ?? null, fn ($q, $v) => $q->where('a.entity_id', $v))
            ->when($f['aksi'] ?? null, fn ($q, $v) => $q->where('a.aksi', $v))
            ->when($f['dari'] ?? null, fn ($q, $v) => $q->where('a.created_at', '>=', Carbon::parse($v)->startOfDay()))
            ->when($f['sampai'] ?? null, fn ($q, $v) => $q->where('a.created_at', '<=', Carbon::parse($v)->endOfDay()))
            ->when($f['before_id'] ?? null, fn ($q, $v) => $q->where('a.id', '<', $v))
            ->orderByDesc('a.id')
            ->limit($limit + 1)
            ->get(['a.id', 'a.user_id', 'u.name as user', 'a.entity_type', 'a.entity_id', 'a.aksi', 'a.alasan',
                'a.before_json', 'a.after_json', 'a.ip', 'a.created_at']);

        $more = $rows->count() > $limit;
        $page = $rows->take($limit)->map(fn ($r) => [
            'id' => $r->id, 'user_id' => $r->user_id, 'user' => $r->user, 'entity_type' => $r->entity_type,
            'entity_id' => $r->entity_id, 'aksi' => $r->aksi, 'alasan' => $r->alasan,
            'before' => $r->before_json ? json_decode($r->before_json, true) : null,
            'after' => $r->after_json ? json_decode($r->after_json, true) : null,
            'ip' => $this->ip($r->ip), 'waktu' => $r->created_at,
        ])->values()->all();

        return ['data' => $page, 'next_before_id' => $more && $page ? end($page)['id'] : null];
    }

    /** Kolom BINARY(16): IPv4 tersimpan 4 byte + padding nol. */
    private function ip(?string $bin): ?string
    {
        if ($bin === null || $bin === '') {
            return null;
        }
        if (strlen($bin) === 16 && substr($bin, 4) === str_repeat("\0", 12)) {
            $bin = substr($bin, 0, 4);
        }

        return @inet_ntop($bin) ?: null;
    }
}
