<?php

namespace App\Modules\Hr\Payroll;

use App\Models\User;
use App\Modules\Accounting\ChartOfAccounts\Account;
use App\Modules\Hr\HrException;
use App\Modules\Hr\Models\SalaryComponent;
use App\Modules\Platform\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/**
 * Master Gaji/Tunjangan. tipe: tunjangan (Dr akun_id), pph21 (Cr Utang PPh 21), bpjs (Cr Utang BPJS), potongan_lain (Cr akun_id).
 * Tunjangan dan potongan_lain wajib punya akun. Komponen yang sudah dipakai tidak dihapus, cukup dinonaktifkan.
 */
class SalaryComponentService
{
    public const TIPE = ['tunjangan', 'pph21', 'bpjs', 'potongan_lain'];

    public function __construct(private AuditLogger $audit)
    {
    }

    public function rules(): array
    {
        return [
            'kode' => ['sometimes', 'string', 'max:30'], 'nama' => ['sometimes', 'string', 'max:120'], 'tipe' => ['sometimes', 'in:' . implode(',', self::TIPE)],
            'akun_id' => ['nullable', 'integer'], 'kena_pajak' => ['sometimes', 'boolean'], 'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function list(array $f): array
    {
        $q = SalaryComponent::query()->orderBy('kode');
        if (isset($f['aktif']) && $f['aktif'] !== '') {
            $q->where('is_aktif', filter_var($f['aktif'], FILTER_VALIDATE_BOOLEAN));
        }

        return ['data' => $q->limit(500)->get()->map(fn ($c) => $this->present($c))->values(), 'next_after_id' => null];
    }

    public function find(int $id): array
    {
        return $this->present(SalaryComponent::query()->find($id) ?? throw HrException::notFound('Komponen gaji'));
    }

    public function create(array $d, User $user): array
    {
        foreach (['kode', 'nama', 'tipe'] as $f) {
            if (empty($d[$f])) {
                throw new HrException("Field {$f} wajib diisi.", 'required_field');
            }
        }
        if (SalaryComponent::query()->where('kode', $d['kode'])->exists()) {
            throw new HrException("Kode komponen '{$d['kode']}' sudah dipakai.", 'duplicate_code');
        }
        $this->checkAccount($d['tipe'], $d['akun_id'] ?? null);
        $c = SalaryComponent::create(array_intersect_key($d, array_flip(['kode', 'nama', 'tipe', 'akun_id', 'kena_pajak'])) + ['is_aktif' => true, 'created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
        $this->audit->log('salary_component', (int) $c->getKey(), 'create', null, $d);

        return $this->present($c);
    }

    public function update(int $id, array $d, User $user): array
    {
        return DB::transaction(function () use ($id, $d, $user) {
            $c = SalaryComponent::query()->lockForUpdate()->find($id) ?? throw HrException::notFound('Komponen gaji');
            if (isset($d['kode']) && SalaryComponent::query()->where('kode', $d['kode'])->where('id', '!=', $id)->exists()) {
                throw new HrException("Kode komponen '{$d['kode']}' sudah dipakai.", 'duplicate_code');
            }
            $tipe = $d['tipe'] ?? $c->tipe;
            if (isset($d['tipe']) && $d['tipe'] !== $c->tipe && (DB::table('payroll_line_components')->where('component_id', $id)->exists() || DB::table('employee_components')->where('component_id', $id)->exists())) {
                throw new HrException('Tipe komponen yang sudah dipakai tidak bisa diubah.', 'type_locked');
            }
            $this->checkAccount($tipe, array_key_exists('akun_id', $d) ? $d['akun_id'] : $c->akun_id);
            $before = $c->only(['kode', 'nama', 'tipe', 'akun_id', 'kena_pajak', 'is_aktif']);
            $c->fill(array_intersect_key($d, array_flip(['kode', 'nama', 'tipe', 'akun_id', 'kena_pajak', 'is_aktif'])));
            if ($c->isDirty()) {
                $c->updated_by = $user->getKey();
                $c->save();
                $this->audit->log('salary_component', $id, 'update', $before, $c->only(array_keys($before)));
            }

            return $this->present($c->refresh());
        });
    }

    public function delete(int $id, User $user): void
    {
        $c = SalaryComponent::query()->find($id) ?? throw HrException::notFound('Komponen gaji');
        if (DB::table('payroll_line_components')->where('component_id', $id)->exists() || DB::table('employee_components')->where('component_id', $id)->exists()) {
            throw new HrException('Komponen sudah dipakai; nonaktifkan saja (is_aktif = false).', 'in_use');
        }
        $this->audit->log('salary_component', $id, 'delete', $c->getAttributes(), null);
        $c->delete();
    }

    private function checkAccount(string $tipe, $akunId): void
    {
        if (in_array($tipe, ['tunjangan', 'potongan_lain'], true) && empty($akunId)) {
            throw new HrException("Komponen bertipe {$tipe} wajib punya akun.", 'account_required');
        }
        if (! empty($akunId)) {
            $a = Account::query()->find((int) $akunId) ?? throw new HrException('Akun tidak ditemukan.', 'account_not_found');
            if (! $a->isPostable()) {
                throw new HrException("Akun {$a->kode} tidak bisa dipakai transaksi.", 'account_invalid');
            }
            $ok = $tipe === 'tunjangan' ? ['expense'] : ['liability'];
            if (in_array($tipe, ['tunjangan', 'potongan_lain'], true) && ! in_array($a->tipe, $tipe === 'tunjangan' ? ['expense', 'cogs'] : ['liability', 'asset'], true)) {
                throw new HrException("Akun {$a->kode} bertipe {$a->tipe}; tidak cocok untuk komponen {$tipe}.", 'account_type');
            }
        }
    }

    private function present(SalaryComponent $c): array
    {
        return ['id' => (int) $c->id, 'kode' => $c->kode, 'nama' => $c->nama, 'tipe' => $c->tipe, 'akun_id' => $c->akun_id, 'kena_pajak' => (bool) $c->kena_pajak, 'is_aktif' => (bool) $c->is_aktif];
    }
}
