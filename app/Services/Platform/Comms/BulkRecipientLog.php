<?php

namespace App\Services\Platform\Comms;

use Illuminate\Support\Facades\DB;
use Throwable;

/** SA-10: catat status kirim email massal per penerima. Galat pencatatan TIDAK PERNAH menghentikan pengiriman. */
final class BulkRecipientLog
{
    public static function hash(string $email): string
    {
        return hash_hmac('sha256', mb_strtolower(trim($email)), (string) config('app.key'));
    }

    /** "owner@contoh.test" menjadi "o***@contoh.test". */
    public static function mask(string $email): string
    {
        $email = trim($email);
        $at = strrpos($email, '@');
        if ($at === false || $at === 0) {
            return mb_substr($email, 0, 1) . '***';
        }

        return mb_substr($email, 0, 1) . '***' . substr($email, $at);
    }

    public static function record(int $bulkId, string $email, bool $ok, ?Throwable $e = null): void
    {
        try {
            $now = now();
            DB::table('platform_bulk_email_recipients')->upsert([[
                'bulk_email_id' => $bulkId, 'email_hash' => self::hash($email), 'email_tersamar' => mb_substr(self::mask($email), 0, 120),
                'status' => $ok ? 'terkirim' : 'gagal', 'galat_kelas' => $ok || ! $e ? null : mb_substr(class_basename($e), 0, 80),
                'diproses_pada' => $now, 'created_at' => $now, 'updated_at' => $now,
            ]], ['bulk_email_id', 'email_hash'], ['email_tersamar', 'status', 'galat_kelas', 'diproses_pada', 'updated_at']);
        } catch (Throwable) {
            // log per penerima hanya pelengkap
        }
    }
}
