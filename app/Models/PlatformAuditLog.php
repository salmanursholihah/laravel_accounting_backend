<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Log aksi Super Admin. Append-only: model menolak ubah/hapus, trigger MySQL menolak di tingkat database. */
class PlatformAuditLog extends Model
{
    public $timestamps = false;

    protected $table = 'platform_audit_logs';

    protected $guarded = [];

    protected $casts = ['detail_json' => 'array', 'created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Log platform bersifat append-only.'));
        static::deleting(fn () => throw new LogicException('Log platform bersifat append-only.'));
    }

    public static function record(?User $actor, string $aksi, ?string $targetType = null, ?int $targetId = null, ?string $targetLabel = null, ?string $alasan = null, array $detail = []): self
    {
        return static::create([
            'actor_id' => $actor?->getKey(),
            'actor_label' => $actor?->email,
            'aksi' => $aksi,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'target_label' => $targetLabel,
            'alasan' => $alasan,
            'detail_json' => $detail ?: null,
            'ip' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
