<?php

namespace App\Services\Hr\Contacts;

use App\Models\User;
use App\Exceptions\HrException;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;

/**
 * Kontak (induk pelanggan/pemasok/karyawan). Penanda peran (is_pelanggan/is_pemasok/is_karyawan) hanya diatur oleh
 * modul perannya masing-masing; di sini read-only. Kontak tidak dihapus, cukup dinonaktifkan (is_aktif = false).
 */
class ContactService
{
    private const FIELDS = ['kode', 'nama', 'alamat', 'kota', 'telepon', 'email', 'npwp', 'nik', 'nama_kontak', 'ponsel'];

    public function __construct(private CurrentCompany $current, private AuditLogger $audit)
    {
    }

    public function rules(): array
    {
        return [
            'kode' => ['sometimes', 'string', 'max:30'], 'nama' => ['sometimes', 'string', 'max:150'], 'alamat' => ['nullable', 'string', 'max:500'],
            'kota' => ['nullable', 'string', 'max:100'], 'telepon' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:150'],
            'npwp' => ['nullable', 'string', 'max:30'], 'nik' => ['nullable', 'regex:/^\d{16}$/'], 'nama_kontak' => ['nullable', 'string', 'max:150'], 'ponsel' => ['nullable', 'string', 'max:30'], 'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function list(array $f): array
    {
        $limit = min(100, max(1, (int) ($f['limit'] ?? 50)));
        $q = DB::table('contacts')->where('company_id', $this->current->id())->orderBy('id');
        if (! empty($f['q'])) {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], trim((string) $f['q'])) . '%';
            $q->where(fn ($w) => $w->where('nama', 'like', $like)->orWhere('kode', 'like', $like));
        }
        if (! empty($f['peran']) && in_array($f['peran'], ['pelanggan', 'pemasok', 'karyawan'], true)) {
            $q->where('is_' . $f['peran'], true);
        }
        if (isset($f['aktif']) && $f['aktif'] !== '') {
            $q->where('is_aktif', filter_var($f['aktif'], FILTER_VALIDATE_BOOLEAN));
        }
        if (! empty($f['after_id'])) {
            $q->where('id', '>', (int) $f['after_id']);
        }
        $rows = $q->limit($limit + 1)->get();

        return ['data' => $rows->take($limit)->map(fn ($r) => $this->present($r))->values(), 'next_after_id' => $rows->count() > $limit ? $rows->take($limit)->last()->id : null];
    }

    public function find(int $id): array
    {
        return $this->present(DB::table('contacts')->where('company_id', $this->current->id())->where('id', $id)->first() ?? throw HrException::notFound('Kontak'));
    }

    public function create(array $d, User $user): array
    {
        foreach (['kode', 'nama'] as $f) {
            if (trim((string) ($d[$f] ?? '')) === '') {
                throw new HrException("Field {$f} wajib diisi.", 'required_field');
            }
        }
        $cid = $this->current->id();
        if (DB::table('contacts')->where('company_id', $cid)->where('kode', trim($d['kode']))->exists()) {
            throw new HrException("Kode kontak '{$d['kode']}' sudah dipakai.", 'duplicate_code');
        }
        $id = (int) DB::table('contacts')->insertGetId(array_intersect_key($d, array_flip(self::FIELDS)) + [
            'company_id' => $cid, 'is_aktif' => true, 'created_by' => $user->getKey(), 'created_at' => now(), 'updated_by' => $user->getKey(), 'updated_at' => now(),
        ]);
        $this->audit->log('contact', $id, 'create', null, array_intersect_key($d, array_flip(self::FIELDS)));

        return $this->find($id);
    }

    public function update(int $id, array $d, User $user): array
    {
        return DB::transaction(function () use ($id, $d, $user) {
            $cid = $this->current->id();
            $row = DB::table('contacts')->where('company_id', $cid)->where('id', $id)->lockForUpdate()->first() ?? throw HrException::notFound('Kontak');
            $set = array_intersect_key($d, array_flip(self::FIELDS));
            if (isset($set['kode']) && DB::table('contacts')->where('company_id', $cid)->where('kode', $set['kode'])->where('id', '!=', $id)->exists()) {
                throw new HrException("Kode kontak '{$set['kode']}' sudah dipakai.", 'duplicate_code');
            }
            if (array_key_exists('is_aktif', $d)) {
                $set['is_aktif'] = (bool) $d['is_aktif'];
            }
            if ($set) {
                DB::table('contacts')->where('id', $id)->update($set + ['updated_by' => $user->getKey(), 'updated_at' => now()]);
                $this->audit->log('contact', $id, 'update', (array) $row, $set);
            }

            return $this->find($id);
        });
    }

    public function delete(int $id, User $user): void
    {
        throw new HrException('Kontak tidak dihapus. Nonaktifkan lewat is_aktif = false.', 'delete_forbidden');
    }

    private function present(object $r): array
    {
        return ['id' => (int) $r->id, 'kode' => $r->kode, 'nama' => $r->nama, 'alamat' => $r->alamat ?? null, 'kota' => $r->kota ?? null, 'telepon' => $r->telepon ?? null,
            'email' => $r->email ?? null, 'npwp' => $r->npwp ?? null, 'nik' => $r->nik ?? null, 'nama_kontak' => $r->nama_kontak ?? null, 'ponsel' => $r->ponsel ?? null, 'is_aktif' => (bool) $r->is_aktif,
            'peran' => ['pelanggan' => (bool) ($r->is_pelanggan ?? false), 'pemasok' => (bool) ($r->is_pemasok ?? false), 'karyawan' => (bool) ($r->is_karyawan ?? false)]];
    }
}
