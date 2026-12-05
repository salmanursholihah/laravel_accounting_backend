<?php

namespace App\Services\Platform\Backup;

use Illuminate\Support\Facades\DB;

/**
 * SA-9: peringatan khusus backup lanjutan. Hanya angka/status, tanpa kredensial dan tanpa data tenant.
 * Dipakai halaman Backup & data. Bentuk keluaran: [['kode' => ..., 'teks' => ...], ...].
 */
class BackupWarnings
{
    public function __construct(private BackupManager $backups, private OffsiteCopier $offsite, private RestoreVerifier $restore)
    {
    }

    public function list(): array
    {
        if ($this->backups->isFake()) {
            return [];
        }
        $out = [];
        if ($this->offsite->enabled()) {
            $latest = DB::table('platform_backup_runs')->where('status', 'sukses')->where('jenis', 'full')->where('driver', 'mysqldump')->orderByDesc('id')->first();
            if ($latest && $latest->salinan_status === 'gagal') {
                $out[] = ['kode' => 'salinan_gagal', 'teks' => 'Salinan backup terakhir ke luar server GAGAL. Backup hanya ada di server ini sampai salinan berhasil. Lihat kolom Salinan luar dan coba lagi.'];
            }
            $okAt = DB::table('platform_backup_runs')->where('salinan_status', 'sukses')->max('salinan_pada');
            $hours = (int) config('platform_ops.offsite.stale_hours', 50);
            if (! $okAt) {
                $out[] = ['kode' => 'salinan_belum_ada', 'teks' => 'Belum ada salinan backup yang tersimpan di luar server.'];
            } elseif (now()->diffInHours($okAt) > $hours) {
                $out[] = ['kode' => 'salinan_usang', 'teks' => "Salinan luar server terakhir yang berhasil lebih tua dari $hours jam."];
            }
        }
        if ($this->restore->enabled()) {
            $ok = $this->backups->lastRealRestoreSuccess();
            $days = (int) config('platform_ops.restore_test.stale_days', 45);
            if (! $ok) {
                $out[] = ['kode' => 'restore_belum_pernah', 'teks' => 'Uji restore sungguhan belum pernah lolos.'];
            } elseif (now()->diffInDays($ok->selesai) > $days) {
                $out[] = ['kode' => 'restore_usang', 'teks' => "Uji restore sungguhan terakhir yang lolos lebih tua dari $days hari."];
            }
        }

        return $out;
    }
}
