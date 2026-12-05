<?php

namespace App\Services\SuperAdmin;

use App\Jobs\SendPlatformBulkEmail;
use App\Models\PlatformAuditLog;
use App\Models\Role;
use App\Models\User;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Menu 11: pengumuman/pemeliharaan, email massal ke Owner, templat email sistem. Semua aksi dicatat di log platform dengan alasan. */
class CommsAdminService
{
    public function saveAnnouncement(User $actor, ?int $id, array $d, string $reason): int
    {
        $d += ['tampil_sampai' => null, 'jadwal_mulai' => null, 'jadwal_selesai' => null];
        if ($d['jenis'] === 'pemeliharaan' && (empty($d['jadwal_mulai']) || (! empty($d['jadwal_selesai']) && $d['jadwal_selesai'] <= $d['jadwal_mulai']))) {
            throw new DomainException('Pemeliharaan wajib punya jadwal mulai, dan jadwal selesai harus setelah jadwal mulai.');
        }
        if (! empty($d['tampil_sampai']) && $d['tampil_sampai'] <= $d['tampil_mulai']) {
            throw new DomainException('Tanggal selesai tampil harus setelah tanggal mulai tampil.');
        }

        $baru = $id === null;

        return DB::transaction(function () use ($actor, $id, $d, $reason, $baru) {
            $v = [
                'jenis' => $d['jenis'], 'judul' => $d['judul'], 'isi' => $d['isi'], 'tingkat' => $d['tingkat'],
                'tampil_mulai' => $d['tampil_mulai'], 'tampil_sampai' => $d['tampil_sampai'] ?: null,
                'jadwal_mulai' => $d['jenis'] === 'pemeliharaan' ? $d['jadwal_mulai'] : null,
                'jadwal_selesai' => $d['jenis'] === 'pemeliharaan' ? ($d['jadwal_selesai'] ?: null) : null,
                'updated_at' => now(),
            ];
            if ($id) {
                if (! DB::table('platform_announcements')->where('id', $id)->lockForUpdate()->exists()) {
                    throw new DomainException('Pengumuman tidak ditemukan.');
                }
                DB::table('platform_announcements')->where('id', $id)->update($v);
            } else {
                $id = (int) DB::table('platform_announcements')->insertGetId($v + ['is_active' => true, 'created_by' => $actor->getKey(), 'created_at' => now()]);
            }
            PlatformAuditLog::record($actor, $baru ? 'announcement.create' : 'announcement.update', 'announcement', $id, $d['judul'], $reason, ['jenis' => $d['jenis'], 'tingkat' => $d['tingkat']]);

            return $id;
        });
    }

    public function setAnnouncementActive(User $actor, int $id, bool $aktif, string $reason): void
    {
        DB::transaction(function () use ($actor, $id, $aktif, $reason) {
            $a = DB::table('platform_announcements')->where('id', $id)->lockForUpdate()->first();
            if (! $a) {
                throw new DomainException('Pengumuman tidak ditemukan.');
            }
            DB::table('platform_announcements')->where('id', $id)->update(['is_active' => $aktif, 'updated_at' => now()]);
            PlatformAuditLog::record($actor, $aktif ? 'announcement.activate' : 'announcement.deactivate', 'announcement', $id, $a->judul, $reason);
        });
    }

    /** Owner sistem dari perusahaan aktif, pengguna aktif, satu baris per alamat email. Hanya nama dan email. */
    public function ownerRecipients(): Collection
    {
        $owner = Role::query()->whereNull('company_id')->where('nama', 'Owner')->where('is_sistem', true)->value('id');
        if (! $owner) {
            return collect();
        }

        return DB::table('company_users as cu')
            ->join('companies as c', 'c.id', '=', 'cu.company_id')->join('users as u', 'u.id', '=', 'cu.user_id')
            ->where('cu.role_id', $owner)->where('cu.status', 'active')->where('c.status', 'active')
            ->where('u.status', 'active')->where('u.is_admin_platform', false)->whereNotNull('u.email')
            ->select('u.email', 'u.name')->get()->unique('email')->values();
    }

    public function createBulkEmail(User $actor, string $subjek, string $isi, string $reason): int
    {
        return DB::transaction(function () use ($actor, $subjek, $isi, $reason) {
            $id = (int) DB::table('platform_bulk_emails')->insertGetId([
                'subjek' => $subjek, 'isi' => $isi, 'status' => 'draft', 'created_by' => $actor->getKey(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            PlatformAuditLog::record($actor, 'bulkmail.create', 'bulk_email', $id, $subjek, $reason);

            return $id;
        });
    }

    /** Antrekan pengiriman. Jumlah target dibekukan saat ini; hanya draft yang bisa dikirim, dan hanya sekali. */
    public function sendBulkEmail(User $actor, int $id, string $reason): int
    {
        $n = DB::transaction(function () use ($actor, $id, $reason) {
            $m = DB::table('platform_bulk_emails')->where('id', $id)->lockForUpdate()->first();
            if (! $m) {
                throw new DomainException('Email massal tidak ditemukan.');
            }
            if ($m->status !== 'draft') {
                throw new DomainException('Email ini sudah dikirim atau sedang diproses.');
            }
            $n = $this->ownerRecipients()->count();
            if ($n === 0) {
                throw new DomainException('Tidak ada Owner aktif sebagai penerima.');
            }
            DB::table('platform_bulk_emails')->where('id', $id)->update(['status' => 'mengantre', 'jumlah_target' => $n, 'updated_at' => now()]);
            PlatformAuditLog::record($actor, 'bulkmail.send', 'bulk_email', $id, $m->subjek, $reason, ['jumlah_penerima' => $n]);

            return $n;
        });
        SendPlatformBulkEmail::dispatch($id);

        return $n;
    }

    public function updateTemplate(User $actor, string $kode, string $subjek, string $isi, bool $aktif, string $reason): void
    {
        DB::transaction(function () use ($actor, $kode, $subjek, $isi, $aktif, $reason) {
            $t = DB::table('platform_email_templates')->where('kode', $kode)->lockForUpdate()->first();
            if (! $t) {
                throw new DomainException('Templat tidak ditemukan.');
            }
            $perlu = (array) json_decode($t->variabel_json ?? '[]', true);
            $tak = array_filter(array_map(fn ($v) => preg_match('/\{' . preg_quote($v, '/') . '\}/', $isi . ' ' . $subjek) ? null : $v, $perlu));
            if (in_array('isi', $perlu, true) && in_array('isi', $tak, true)) {
                throw new DomainException('Templat wajib memuat {isi} agar isi pesan tidak hilang.');
            }
            DB::table('platform_email_templates')->where('kode', $kode)->update(['subjek' => $subjek, 'isi' => $isi, 'is_active' => $aktif, 'updated_by' => $actor->getKey(), 'updated_at' => now()]);
            PlatformAuditLog::record($actor, 'emailtemplate.update', 'email_template', (int) $t->id, $kode, $reason, ['aktif' => $aktif]);
        });
    }
}
