<?php

namespace App\Services\Sales\CheckIn;

use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Tenancy\CurrentCompany;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

/** B18: Check In kunjungan petugas ke pelanggan/kontak (lokasi + waktu). Catatan bersifat tetap: tidak diubah dan tidak dihapus. */
class CheckInService
{
    public function __construct(private CurrentCompany $current, private AuditLogger $audit)
    {
    }

    public function rules(): array
    {
        return [
            'contact_id' => ['nullable', 'integer'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
            'waktu' => ['nullable', 'date'],
            'aktivitas' => ['nullable', 'string', 'max:120'],
            'catatan' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string,mixed> baris check_ins */
    public function record(array $d, User $user): array
    {
        $cid = $this->current->id();
        $contactId = ! empty($d['contact_id']) ? (int) $d['contact_id'] : null;
        if ($contactId && ! DB::table('contacts')->where('company_id', $cid)->where('id', $contactId)->where('is_aktif', true)->exists()) {
            throw new DomainException('Kontak tidak ditemukan atau nonaktif.');
        }
        $waktu = ! empty($d['waktu']) ? Carbon::parse($d['waktu'], 'Asia/Jakarta') : now('Asia/Jakarta');
        if ($waktu->isFuture() && $waktu->diffInMinutes(now()) > 10) {
            throw new DomainException('Waktu check-in tidak boleh di masa depan.');
        }

        return DB::transaction(function () use ($cid, $user, $contactId, $d, $waktu) {
            $id = DB::table('check_ins')->insertGetId([
                'company_id' => $cid, 'user_id' => $user->getKey(), 'contact_id' => $contactId,
                'latitude' => $d['latitude'] ?? null, 'longitude' => $d['longitude'] ?? null,
                'waktu' => $waktu->format('Y-m-d H:i:s'), 'aktivitas' => $d['aktivitas'] ?? null, 'catatan' => $d['catatan'] ?? null,
                'created_by' => $user->getKey(), 'created_at' => now(), 'updated_by' => $user->getKey(), 'updated_at' => now(),
            ]);
            $this->audit->log('check_in', $id, 'create', null, ['contact_id' => $contactId, 'aktivitas' => $d['aktivitas'] ?? null], null, null, (int) $user->getKey());

            return (array) DB::table('check_ins')->find($id);
        });
    }

    /** @return \Illuminate\Support\Collection<int,object> */
    public function list(array $f = [], int $limit = 200)
    {
        return DB::table('check_ins as c')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->leftJoin('contacts as k', 'k.id', '=', 'c.contact_id')
            ->where('c.company_id', $this->current->id())
            ->when($f['user_id'] ?? null, fn ($q, $v) => $q->where('c.user_id', $v))
            ->when($f['contact_id'] ?? null, fn ($q, $v) => $q->where('c.contact_id', $v))
            ->when($f['dari'] ?? null, fn ($q, $v) => $q->where('c.waktu', '>=', $v . ' 00:00:00'))
            ->when($f['sampai'] ?? null, fn ($q, $v) => $q->where('c.waktu', '<=', $v . ' 23:59:59'))
            ->orderByDesc('c.waktu')->orderByDesc('c.id')->limit($limit)
            ->get(['c.id', 'c.user_id', 'c.contact_id', 'c.latitude', 'c.longitude', 'c.waktu', 'c.aktivitas', 'c.catatan', 'u.name as petugas', 'k.nama as kontak']);
    }
}
