<?php

namespace App\Services\Platform\Maintenance;

use App\Models\PlatformAuditLog;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Mode pemeliharaan tingkat aplikasi (bukan `artisan down`, supaya /platform tetap bisa dibuka untuk menyudahinya).
 * Status disimpan di platform_state['maintenance']; dibaca middleware lewat cache pendek.
 */
class MaintenanceService
{
    private const KEY = 'maintenance';

    private const CACHE = 'platform.maintenance.state';

    /** @return array{aktif:bool,pesan:?string,sejak:?string,perkiraan_selesai:?string,otomatis:bool} */
    public function state(bool $fresh = false): array
    {
        $read = function () {
            $row = DB::table('platform_state')->where('kunci', self::KEY)->first();
            $v = $row && $row->nilai_json ? json_decode($row->nilai_json, true) : [];

            return ['aktif' => (bool) ($v['aktif'] ?? false), 'pesan' => $v['pesan'] ?? null, 'sejak' => $v['sejak'] ?? null, 'perkiraan_selesai' => $v['perkiraan_selesai'] ?? null, 'otomatis' => (bool) ($v['otomatis'] ?? false)];
        };
        if ($fresh) {
            Cache::forget(self::CACHE);

            return $read();
        }

        return Cache::remember(self::CACHE, 10, $read);
    }

    public function enable(User $actor, string $pesan, ?string $perkiraanSelesai, string $reason, bool $otomatis = false): void
    {
        $pesan = trim($pesan);
        if ($pesan === '') {
            throw new DomainException('Pesan untuk pengguna wajib diisi.');
        }
        $this->write($actor, ['aktif' => true, 'pesan' => mb_substr($pesan, 0, 300), 'sejak' => now()->toDateTimeString(), 'perkiraan_selesai' => $perkiraanSelesai, 'otomatis' => $otomatis && $perkiraanSelesai !== null]);
        PlatformAuditLog::record($actor, 'maintenance.enable', 'platform', null, 'mode pemeliharaan', $reason, ['perkiraan_selesai' => $perkiraanSelesai, 'otomatis' => $otomatis && $perkiraanSelesai !== null]);
    }

    public function disable(User $actor, string $reason): void
    {
        if (! $this->state(true)['aktif']) {
            throw new DomainException('Mode pemeliharaan sedang tidak aktif.');
        }
        $this->write($actor, ['aktif' => false]);
        PlatformAuditLog::record($actor, 'maintenance.disable', 'platform', null, 'mode pemeliharaan', $reason);
    }

    /** SA-6d: matikan otomatis bila dipilih saat mengaktifkan dan perkiraan selesai sudah lewat. @return bool true bila dimatikan */
    public function expireIfDue(): bool
    {
        $s = $this->state(true);
        if (! $s['aktif'] || ! $s['otomatis'] || ! $s['perkiraan_selesai'] || \Illuminate\Support\Carbon::parse($s['perkiraan_selesai'])->gt(now())) {
            return false;
        }
        DB::table('platform_state')->updateOrInsert(['kunci' => self::KEY], ['nilai_json' => json_encode(['aktif' => false]), 'updated_by' => null, 'updated_at' => now()]);
        Cache::forget(self::CACHE);
        PlatformAuditLog::record(null, 'maintenance.disable', 'platform', null, 'mode pemeliharaan', 'Berakhir otomatis sesuai perkiraan selesai', ['otomatis' => true]);

        return true;
    }

    private function write(User $actor, array $v): void
    {
        DB::table('platform_state')->updateOrInsert(['kunci' => self::KEY], ['nilai_json' => json_encode($v), 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
        Cache::forget(self::CACHE);
    }
}
