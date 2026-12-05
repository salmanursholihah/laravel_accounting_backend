<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoginHistory extends Model
{
    public $timestamps = false;

    protected $table = 'login_histories';

    protected $guarded = [];

    protected $casts = ['success' => 'boolean', 'created_at' => 'datetime'];

    public static function record(?int $userId, ?string $email, bool $success, string $area = 'panel'): void
    {
        $r = request();
        static::create([
            'user_id' => $userId,
            'email' => $email ? mb_substr($email, 0, 190) : null,
            'success' => $success,
            'area' => $area,
            'ip' => $r?->ip(),
            'user_agent' => $r ? mb_substr((string) $r->userAgent(), 0, 255) : null,
            'created_at' => now(),
        ]);
    }
}
