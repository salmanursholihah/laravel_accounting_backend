<?php

namespace App\Services\SuperAdmin;

use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Services\Platform\Integrations\PlatformIntegrations as PI;
use DomainException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Menu 8: simpan default global. Rahasia: isian kosong = tetap; centang hapus = dikosongkan. Log audit tidak pernah memuat nilai rahasia. */
class IntegrationAdminService
{
    private const NEED = ['ai' => ['api_key'], 'smtp' => ['host', 'port', 'from_address'], 'midtrans' => ['server_key']];

    public function save(User $actor, string $kunci, array $meta, array $rahasia, array $hapus, string $reason): void
    {
        if (! isset(PI::DEF[$kunci])) {
            throw new DomainException('Integrasi tidak dikenal.');
        }
        DB::transaction(function () use ($actor, $kunci, $meta, $rahasia, $hapus, $reason) {
            $pi = app(PI::class);
            DB::table('platform_integration_settings')->where('kunci', $kunci)->lockForUpdate()->first();
            $secrets = $pi->secrets($kunci);
            $diubah = $dihapus = [];
            foreach (array_keys(PI::DEF[$kunci]['rahasia']) as $f) {
                if (in_array($f, $hapus, true)) {
                    if (isset($secrets[$f])) {
                        unset($secrets[$f]);
                        $dihapus[] = $f;
                    }
                } elseif (trim((string) ($rahasia[$f] ?? '')) !== '') {
                    $secrets[$f] = trim((string) $rahasia[$f]);
                    $diubah[] = $f;
                }
            }
            $meta = array_intersect_key(array_map(fn ($v) => $v === null ? null : trim((string) $v), $meta), array_flip(PI::DEF[$kunci]['meta']));
            if (($meta['status'] ?? 'nonaktif') === 'aktif') {
                foreach (self::NEED[$kunci] as $f) {
                    $ada = array_key_exists($f, PI::DEF[$kunci]['rahasia']) ? ! empty($secrets[$f]) : ! empty($meta[$f]);
                    if (! $ada) {
                        throw new DomainException("Isian {$f} wajib diisi untuk mengaktifkan {$kunci}.");
                    }
                }
            }
            $vals = ['nilai_terenkripsi' => $secrets ? Crypt::encryptString(json_encode($secrets)) : null, 'meta_json' => json_encode($meta), 'updated_by' => $actor->getKey(), 'updated_at' => now()];
            $row = DB::table('platform_integration_settings')->where('kunci', $kunci)->first();
            $row ? DB::table('platform_integration_settings')->where('kunci', $kunci)->update($vals) : DB::table('platform_integration_settings')->insert($vals + ['kunci' => $kunci, 'created_at' => now()]);
            // Detail audit: pengaturan non-rahasia saja + NAMA kolom rahasia yang berubah, tanpa nilai.
            $tanpaKataSandi = array_diff_key($meta, ['username' => 1]);
            PlatformAuditLog::record($actor, 'integration.update', 'integration', null, $kunci, $reason, ['meta' => $tanpaKataSandi, 'rahasia_diubah' => $diubah, 'rahasia_dihapus' => $dihapus]);
        });
    }
}
