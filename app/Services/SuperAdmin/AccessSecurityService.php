<?php

namespace App\Services\SuperAdmin;

use App\Models\PlatformAuditLog;
use App\Models\User;
use DomainException;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * SA-7: pengamanan akses /platform. (1) Daftar IP yang diizinkan, mati secara bawaan; pengaktifan dan penghapusan ditolak bila
 * mengunci IP pelaku sendiri. (2) Batas waktu sesi khusus Super Admin: idle dan maksimum. Semua perubahan wajib alasan dan tercatat.
 * Katup darurat di server: `php artisan platform:ip-allowlist-off` atau PLATFORM_IP_ALLOWLIST_BYPASS=true di .env.
 */
class AccessSecurityService
{
    private const FLAG = 'ip_allowlist';

    private const SESI = 'sa_security';

    private const C_FLAG = 'sa.security.ipflag';

    private const C_SESI = 'sa.security.session';

    // ---------- IP allowlist ----------

    public function ipActive(): bool
    {
        return Cache::remember(self::C_FLAG, 30, fn () => (bool) ($this->state(self::FLAG)['aktif'] ?? false));
    }

    public function entries(): Collection
    {
        return DB::table('platform_ip_allowlist')->orderBy('id')->get();
    }

    public function allows(string $ip, ?Collection $entries = null): bool
    {
        $list = ($entries ?? $this->entries())->pluck('cidr')->all();

        return $list !== [] && IpUtils::checkIp($ip, $list);
    }

    /** Dipakai middleware: lolos bila allowlist mati, bypass .env aktif, atau IP terdaftar. */
    public function permits(string $ip): bool
    {
        if (config('platform_ops.ip_allowlist_bypass') || ! $this->ipActive()) {
            return true;
        }

        return $this->allows($ip);
    }

    public function normalize(string $in): string
    {
        $in = trim($in);
        if (str_contains($in, '/')) {
            [$ip, $mask] = array_pad(explode('/', $in, 2), 2, '');
            $v6 = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false;
            if (filter_var($ip, FILTER_VALIDATE_IP) === false || ! ctype_digit($mask)) {
                throw new DomainException('Alamat IP atau CIDR tidak valid.');
            }
            $min = $v6 ? 32 : 8;
            if ((int) $mask < $min || (int) $mask > ($v6 ? 128 : 32)) {
                throw new DomainException('Rentang CIDR tidak valid atau terlalu luas (minimal /' . $min . ').');
            }

            return $ip . '/' . (int) $mask;
        }
        if (filter_var($in, FILTER_VALIDATE_IP) === false) {
            throw new DomainException('Alamat IP atau CIDR tidak valid.');
        }

        return $in;
    }

    public function add(User $actor, string $cidr, ?string $label, string $reason): void
    {
        $cidr = $this->normalize($cidr);
        if (DB::table('platform_ip_allowlist')->where('cidr', $cidr)->exists()) {
            throw new DomainException('Alamat itu sudah ada di daftar.');
        }
        $id = DB::table('platform_ip_allowlist')->insertGetId(['cidr' => $cidr, 'label' => $label ? mb_substr($label, 0, 120) : null, 'created_by' => $actor->getKey(), 'created_at' => now()]);
        PlatformAuditLog::record($actor, 'ipallow.add', 'ip_allowlist', $id, $cidr, $reason);
    }

    public function remove(User $actor, int $id, string $currentIp, string $reason): void
    {
        $row = DB::table('platform_ip_allowlist')->where('id', $id)->first();
        if (! $row) {
            throw new DomainException('Entri tidak ditemukan.');
        }
        if ($this->ipActive() && ! $this->allows($currentIp, $this->entries()->where('id', '!=', $id))) {
            throw new DomainException('Ditolak: penghapusan ini membuat IP Anda sendiri tidak lagi diizinkan. Nonaktifkan daftar IP lebih dulu atau tambahkan IP Anda.');
        }
        DB::table('platform_ip_allowlist')->where('id', $id)->delete();
        PlatformAuditLog::record($actor, 'ipallow.remove', 'ip_allowlist', $id, $row->cidr, $reason);
    }

    public function enable(User $actor, string $currentIp, string $reason): void
    {
        if (! $this->allows($currentIp)) {
            throw new DomainException('Ditolak: IP Anda saat ini (' . $currentIp . ') belum ada di daftar, sehingga Anda akan terkunci. Tambahkan dulu.');
        }
        $this->writeFlag($actor, true);
        PlatformAuditLog::record($actor, 'ipallow.enable', 'platform', null, 'daftar IP', $reason, ['jumlah_entri' => $this->entries()->count()]);
    }

    public function disable(User $actor, string $reason): void
    {
        $this->writeFlag($actor, false);
        PlatformAuditLog::record($actor, 'ipallow.disable', 'platform', null, 'daftar IP', $reason);
    }

    /** Katup darurat dari server (artisan). */
    public function disableFromCli(): void
    {
        $this->writeFlag(null, false);
        PlatformAuditLog::record(null, 'ipallow.disable_cli', 'platform', null, 'daftar IP', 'Dinonaktifkan dari server (artisan)');
    }

    private function writeFlag(?User $actor, bool $aktif): void
    {
        DB::table('platform_state')->updateOrInsert(['kunci' => self::FLAG], ['nilai_json' => json_encode(['aktif' => $aktif]), 'updated_by' => $actor?->getKey(), 'updated_at' => now()]);
        Cache::forget(self::C_FLAG);
    }

    // ---------- Batas waktu sesi ----------

    /** @return array{idle_menit:int, maks_jam:int} */
    public function sessionSettings(): array
    {
        return Cache::remember(self::C_SESI, 30, function () {
            $v = $this->state(self::SESI);

            return ['idle_menit' => (int) ($v['idle_menit'] ?? config('platform_ops.session.idle_menit', 30)), 'maks_jam' => (int) ($v['maks_jam'] ?? config('platform_ops.session.maks_jam', 8))];
        });
    }

    public function saveSession(User $actor, int $idleMenit, int $maksJam, string $reason): void
    {
        if ($idleMenit < 5 || $idleMenit > 240 || $maksJam < 1 || $maksJam > 24) {
            throw new DomainException('Idle 5-240 menit dan maksimum 1-24 jam.');
        }
        DB::table('platform_state')->updateOrInsert(['kunci' => self::SESI], ['nilai_json' => json_encode(['idle_menit' => $idleMenit, 'maks_jam' => $maksJam]), 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
        Cache::forget(self::C_SESI);
        PlatformAuditLog::record($actor, 'session.update', 'platform', null, 'batas sesi', $reason, ['idle_menit' => $idleMenit, 'maks_jam' => $maksJam]);
    }

    /** Dipanggil tiap request platform. True = sesi sudah lewat batas (pemanggil yang mengeluarkan pengguna). Selain itu, menyegarkan aktivitas. */
    public function sessionExpired(Session $s): bool
    {
        $now = now()->timestamp;
        $cfg = $this->sessionSettings();
        $last = $s->get('sa_last_activity');
        $start = $s->get('sa_login_at');
        if ($last !== null && $now - (int) $last > $cfg['idle_menit'] * 60) {
            return true;
        }
        if ($start !== null && $now - (int) $start > $cfg['maks_jam'] * 3600) {
            return true;
        }
        $s->put('sa_last_activity', $now);
        if ($start === null) {
            $s->put('sa_login_at', $now);
        }

        return false;
    }

    private function state(string $kunci): array
    {
        $j = DB::table('platform_state')->where('kunci', $kunci)->value('nilai_json');

        return $j ? (array) json_decode($j, true) : [];
    }
}
