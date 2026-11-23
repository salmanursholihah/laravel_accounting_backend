<?php

namespace App\Modules\Hr\Employees;

use App\Models\User;
use App\Modules\Accounting\Support\Money;
use App\Modules\Hr\HrException;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\SalaryComponent;
use App\Modules\Platform\Audit\AuditLogger;
use App\Modules\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;

/** Karyawan (ekstensi 1:1 contacts) beserta komponen gaji tetapnya (employee_components). */
class EmployeeService
{
    private const CONTACT = ['kode', 'nama', 'alamat', 'kota', 'telepon', 'email', 'npwp'];
    private const EXT = ['nik', 'jabatan', 'departemen', 'tanggal_masuk', 'gaji_pokok', 'status'];

    public function __construct(private CurrentCompany $current, private AuditLogger $audit)
    {
    }

    public function rules(): array
    {
        return [
            'contact_id' => ['sometimes', 'integer'], 'kode' => ['sometimes', 'string', 'max:30'], 'nama' => ['sometimes', 'string', 'max:150'],
            'alamat' => ['nullable', 'string', 'max:500'], 'kota' => ['nullable', 'string', 'max:100'], 'telepon' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'], 'npwp' => ['nullable', 'string', 'max:30'],
            'nik' => ['nullable', 'string', 'max:40'], 'jabatan' => ['nullable', 'string', 'max:100'], 'departemen' => ['nullable', 'string', 'max:100'],
            'tanggal_masuk' => ['nullable', 'date'], 'gaji_pokok' => ['sometimes', 'regex:/^\d+(\.\d{1,4})?$/'], 'status' => ['sometimes', 'in:aktif,nonaktif'],
            'components' => ['sometimes', 'array', 'max:50'], 'components.*.component_id' => ['required', 'integer'], 'components.*.nominal' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
        ];
    }

    public function list(array $f): array
    {
        $limit = min(100, max(1, (int) ($f['limit'] ?? 50)));
        $q = DB::table('employees as e')->join('contacts as k', fn ($j) => $j->on('k.id', '=', 'e.contact_id')->on('k.company_id', '=', 'e.company_id'))
            ->where('e.company_id', $this->current->id())->orderBy('e.id')->select('e.id');
        if (! empty($f['q'])) {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], trim((string) $f['q'])) . '%';
            $q->where(fn ($w) => $w->where('k.nama', 'like', $like)->orWhere('k.kode', 'like', $like)->orWhere('e.nik', 'like', $like));
        }
        if (! empty($f['status'])) {
            $q->where('e.status', $f['status']);
        }
        if (! empty($f['after_id'])) {
            $q->where('e.id', '>', (int) $f['after_id']);
        }
        $ids = $q->limit($limit + 1)->pluck('e.id');
        $rows = Employee::query()->whereIn('id', $ids->take($limit))->orderBy('id')->get();

        return ['data' => $rows->map(fn ($e) => $this->present($e, false))->values(), 'next_after_id' => $ids->count() > $limit ? $ids[$limit - 1] : null];
    }

    public function find(int $id): array
    {
        return $this->present(Employee::query()->find($id) ?? throw HrException::notFound('Karyawan'), true);
    }

    public function create(array $d, User $user): array
    {
        return DB::transaction(function () use ($d, $user) {
            $cid = $this->current->id();
            $now = now();
            if (! empty($d['contact_id'])) {
                $contact = DB::table('contacts')->where('company_id', $cid)->where('id', $d['contact_id'])->lockForUpdate()->first() ?? throw HrException::notFound('Kontak');
                if (DB::table('employees')->where('company_id', $cid)->where('contact_id', $contact->id)->exists()) {
                    throw new HrException('Kontak ini sudah menjadi karyawan.', 'employee_exists');
                }
                DB::table('contacts')->where('id', $contact->id)->update(['is_karyawan' => true, 'updated_by' => $user->getKey(), 'updated_at' => $now]);
                $contactId = (int) $contact->id;
            } else {
                foreach (['kode', 'nama'] as $f) {
                    if (trim((string) ($d[$f] ?? '')) === '') {
                        throw new HrException("Field {$f} wajib diisi.", 'required_field');
                    }
                }
                if (DB::table('contacts')->where('company_id', $cid)->where('kode', trim($d['kode']))->exists()) {
                    throw new HrException("Kode kontak '{$d['kode']}' sudah dipakai.", 'duplicate_code');
                }
                $contactId = (int) DB::table('contacts')->insertGetId(array_intersect_key($d, array_flip(self::CONTACT)) + [
                    'company_id' => $cid, 'is_karyawan' => true, 'is_aktif' => true, 'created_by' => $user->getKey(), 'created_at' => $now, 'updated_by' => $user->getKey(), 'updated_at' => $now,
                ]);
            }
            $e = Employee::create(array_intersect_key($d, array_flip(self::EXT)) + ['contact_id' => $contactId, 'gaji_pokok' => $d['gaji_pokok'] ?? '0', 'status' => $d['status'] ?? 'aktif', 'created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
            $this->syncComponents($e, $d['components'] ?? [], $user);
            $this->audit->log('employee', (int) $e->getKey(), 'create', null, ['contact_id' => $contactId] + array_intersect_key($d, array_flip(self::EXT)));

            return $this->present($e->refresh(), true);
        });
    }

    public function update(int $id, array $d, User $user): array
    {
        return DB::transaction(function () use ($id, $d, $user) {
            $e = Employee::query()->lockForUpdate()->find($id) ?? throw HrException::notFound('Karyawan');
            $cid = $this->current->id();
            $contact = array_intersect_key($d, array_flip(self::CONTACT));
            if (isset($contact['kode']) && DB::table('contacts')->where('company_id', $cid)->where('kode', $contact['kode'])->where('id', '!=', $e->contact_id)->exists()) {
                throw new HrException("Kode kontak '{$contact['kode']}' sudah dipakai.", 'duplicate_code');
            }
            if ($contact) {
                DB::table('contacts')->where('company_id', $cid)->where('id', $e->contact_id)->update($contact + ['updated_by' => $user->getKey(), 'updated_at' => now()]);
            }
            $before = $e->only(self::EXT);
            $e->fill(array_intersect_key($d, array_flip(self::EXT)));
            if ($e->isDirty()) {
                $e->updated_by = $user->getKey();
                $e->save();
                $this->audit->log('employee', $id, 'update', $before, $e->only(self::EXT));
            }
            if (array_key_exists('components', $d)) {
                $this->syncComponents($e, $d['components'] ?? [], $user);
            }

            return $this->present($e->refresh(), true);
        });
    }

    public function delete(int $id, User $user): void
    {
        $e = Employee::query()->find($id) ?? throw HrException::notFound('Karyawan');
        if (DB::table('payroll_run_lines')->where('company_id', $this->current->id())->where('employee_id', $id)->exists()) {
            throw new HrException('Karyawan sudah punya riwayat gaji; ubah status menjadi nonaktif.', 'in_use');
        }
        DB::transaction(function () use ($e, $user) {
            DB::table('employee_components')->where('employee_id', $e->getKey())->delete();
            DB::table('contacts')->where('company_id', $this->current->id())->where('id', $e->contact_id)->update(['is_karyawan' => false, 'updated_by' => $user->getKey(), 'updated_at' => now()]);
            $this->audit->log('employee', (int) $e->getKey(), 'delete', $e->getAttributes(), null);
            $e->delete();
        });
    }

    /** Komponen tetap karyawan: [component_id => nominal]. Dipakai juga oleh PayrollService. */
    public function componentsOf(int $employeeId): array
    {
        return DB::table('employee_components')->where('company_id', $this->current->id())->where('employee_id', $employeeId)->pluck('nominal', 'component_id')->all();
    }

    private function syncComponents(Employee $e, array $rows, User $user): void
    {
        $comps = SalaryComponent::query()->where('is_aktif', true)->whereIn('id', array_column($rows, 'component_id'))->get()->keyBy('id');
        $seen = [];
        $ins = [];
        foreach (array_values($rows) as $i => $r) {
            $n = $i + 1;
            if (! isset($comps[(int) $r['component_id']])) {
                throw new HrException("Komponen {$n}: tidak ditemukan atau nonaktif.", 'component_invalid');
            }
            if (isset($seen[$r['component_id']])) {
                throw new HrException("Komponen {$n}: dobel.", 'duplicate_component');
            }
            $seen[$r['component_id']] = true;
            if (Money::cmp(Money::round((string) $r['nominal']), '0') <= 0) {
                throw new HrException("Komponen {$n}: nominal harus lebih dari 0.", 'component_amount');
            }
            $ins[] = ['company_id' => $e->company_id, 'employee_id' => $e->getKey(), 'component_id' => (int) $r['component_id'], 'nominal' => Money::round((string) $r['nominal']),
                'created_by' => $user->getKey(), 'updated_by' => $user->getKey(), 'created_at' => now(), 'updated_at' => now()];
        }
        DB::table('employee_components')->where('employee_id', $e->getKey())->delete();
        if ($ins) {
            DB::table('employee_components')->insert($ins);
        }
    }

    private function present(Employee $e, bool $detail): array
    {
        $k = DB::table('contacts')->where('company_id', $e->company_id)->where('id', $e->contact_id)->first();
        $out = ['id' => (int) $e->id, 'contact_id' => (int) $e->contact_id, 'kode' => $k?->kode, 'nama' => $k?->nama, 'nik' => $e->nik, 'jabatan' => $e->jabatan,
            'departemen' => $e->departemen, 'tanggal_masuk' => $e->tanggal_masuk?->toDateString(), 'gaji_pokok' => (string) $e->gaji_pokok, 'status' => $e->status];
        if ($detail) {
            $out += ['alamat' => $k?->alamat, 'kota' => $k?->kota, 'telepon' => $k?->telepon, 'email' => $k?->email, 'npwp' => $k?->npwp,
                'components' => collect($this->componentsOf((int) $e->id))->map(fn ($n, $cid) => ['component_id' => (int) $cid, 'nominal' => (string) $n])->values()->all()];
        }

        return $out;
    }
}
