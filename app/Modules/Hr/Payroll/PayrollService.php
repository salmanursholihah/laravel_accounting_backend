<?php

namespace App\Modules\Hr\Payroll;

use App\Models\User;
use App\Modules\Accounting\Periods\PeriodService;
use App\Modules\Accounting\Support\Money;
use App\Modules\Hr\Employees\EmployeeService;
use App\Modules\Hr\HrException;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\PayrollRun;
use App\Modules\Hr\Models\PayrollRunLine;
use App\Modules\Hr\Models\SalaryComponent;
use App\Modules\Platform\Audit\AuditLogger;
use App\Modules\Platform\Tenancy\CurrentCompany;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Draft Pencatatan Gaji (UC-19). Satu dokumen = satu periode gaji, satu baris per karyawan, tiap baris punya komponen
 * (tunjangan menambah, potongan mengurangi). dari_karyawan=true mengisi baris otomatis dari semua karyawan aktif beserta komponen tetapnya.
 * Nomor dan jurnal terjadi saat Posting (PayrollPostingHandler). Satu karyawan hanya boleh sekali per periode gaji (di dokumen non-Void).
 */
class PayrollService
{
    public const DOC = 'payroll_run';

    public function __construct(private CurrentCompany $current, private AuditLogger $audit, private PeriodService $periods, private EmployeeService $employees)
    {
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date'], 'periode_gaji' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'], 'tanggal_bayar' => ['nullable', 'date'],
            'rekening_pembayaran_id' => ['nullable', 'integer'], 'memo' => ['nullable', 'string', 'max:500'], 'version' => ['sometimes', 'integer', 'min:1'],
            'dari_karyawan' => ['sometimes', 'boolean'],
            'lines' => ['sometimes', 'array', 'max:500'], 'lines.*.employee_id' => ['required', 'integer'], 'lines.*.gaji_pokok' => ['nullable', 'regex:/^\d+(\.\d{1,4})?$/'],
            'lines.*.components' => ['sometimes', 'array', 'max:50'], 'lines.*.components.*.component_id' => ['required', 'integer'],
            'lines.*.components.*.nominal' => ['nullable', 'regex:/^\d+(\.\d{1,4})?$/'],
        ];
    }

    public function list(array $f): array
    {
        $limit = min(100, max(1, (int) ($f['limit'] ?? 50)));
        $q = PayrollRun::query()->orderByDesc('id');
        foreach (['status', 'periode_gaji'] as $k) {
            if (! empty($f[$k])) {
                $q->where($k, $f[$k]);
            }
        }
        if (! empty($f['before_id'])) {
            $q->where('id', '<', (int) $f['before_id']);
        }
        $rows = $q->limit($limit + 1)->get();

        return ['data' => $rows->take($limit)->map(fn ($r) => $this->present($r, false))->values(), 'next_before_id' => $rows->count() > $limit ? $rows->take($limit)->last()->id : null];
    }

    public function find(int $id): array
    {
        return $this->present(PayrollRun::query()->with('lines')->find($id) ?? throw HrException::notFound('Pencatatan gaji'), true);
    }

    public function create(array $data, User $user): PayrollRun
    {
        [$header, $lines] = $this->prepare($data, null);

        return DB::transaction(function () use ($header, $lines, $user) {
            $doc = PayrollRun::create($header + ['status' => 'draft', 'version' => 1, 'created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
            $this->writeLines($doc, $lines);
            $this->audit->log(self::DOC, (int) $doc->getKey(), 'create', null, $header + ['jumlah_karyawan' => count($lines)]);

            return $doc->load('lines');
        });
    }

    public function update(int $id, array $data, User $user): PayrollRun
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $doc = PayrollRun::query()->lockForUpdate()->find($id) ?? throw HrException::notFound('Pencatatan gaji');
            if ($doc->status !== 'draft') {
                throw HrException::notDraft((string) $doc->status);
            }
            if (isset($data['version']) && (int) $data['version'] !== (int) $doc->version) {
                throw HrException::conflict();
            }
            [$header, $lines] = $this->prepare($data, $id);
            $doc->forceFill($header + ['version' => (int) $doc->version + 1, 'updated_by' => $user->getKey()])->save();
            $this->clearLines($id);
            $this->writeLines($doc, $lines);
            $this->audit->log(self::DOC, $id, 'update', null, $header + ['jumlah_karyawan' => count($lines)]);

            return $doc->load('lines');
        });
    }

    public function delete(int $id, User $user): void
    {
        DB::transaction(function () use ($id) {
            $doc = PayrollRun::query()->lockForUpdate()->find($id) ?? throw HrException::notFound('Pencatatan gaji');
            if ($doc->status !== 'draft') {
                throw HrException::notDraft((string) $doc->status);
            }
            $this->audit->log(self::DOC, $id, 'delete', $doc->getAttributes(), null);
            $this->clearLines($id);
            $doc->delete();
        });
    }

    public function present(PayrollRun $d, bool $withLines): array
    {
        $out = ['id' => (int) $d->id, 'nomor' => $d->nomor, 'tanggal' => $d->tanggal?->toDateString(), 'periode_gaji' => $d->periode_gaji, 'tanggal_bayar' => $d->tanggal_bayar?->toDateString(),
            'rekening_pembayaran_id' => $d->rekening_pembayaran_id, 'status' => $d->status, 'version' => (int) $d->version, 'total_bruto' => (string) $d->total_bruto,
            'total_potongan' => (string) $d->total_potongan, 'total_bersih' => (string) $d->total_bersih, 'memo' => $d->memo, 'journal_id' => $d->journal_id];
        if ($withLines) {
            $comps = DB::table('payroll_line_components as c')->join('salary_components as s', 's.id', '=', 'c.component_id')
                ->whereIn('c.payroll_line_id', $d->lines->pluck('id')->all())->get(['c.payroll_line_id', 'c.component_id', 'c.nominal', 's.nama', 's.tipe'])->groupBy('payroll_line_id');
            $names = DB::table('employees as e')->join('contacts as k', 'k.id', '=', 'e.contact_id')->whereIn('e.id', $d->lines->pluck('employee_id')->all())->pluck('k.nama', 'e.id');
            $out['lines'] = $d->lines->map(fn ($l) => [
                'line_no' => (int) $l->line_no, 'employee_id' => (int) $l->employee_id, 'nama' => $names[$l->employee_id] ?? null, 'gaji_pokok' => (string) $l->gaji_pokok,
                'total_tunjangan' => (string) $l->total_tunjangan, 'total_potongan' => (string) $l->total_potongan, 'bersih' => (string) $l->bersih,
                'components' => ($comps[$l->id] ?? collect())->map(fn ($c) => ['component_id' => (int) $c->component_id, 'nama' => $c->nama, 'tipe' => $c->tipe, 'nominal' => (string) $c->nominal])->values()->all(),
            ])->values()->all();
        }

        return $out;
    }

    // ------------------------------------------------------------------------------------------- internal

    /** @return array{0: array, 1: list<array>} */
    private function prepare(array $data, ?int $exceptId): array
    {
        $tanggal = Carbon::parse($data['tanggal'])->toDateString();
        $this->periods->assertPostable($tanggal);
        $cid = $this->current->id();

        $rek = $data['rekening_pembayaran_id'] ?? null;
        if ($rek !== null && ! DB::table('bank_accounts')->where('company_id', $cid)->where('id', (int) $rek)->exists()) {
            throw new HrException('Rekening pembayaran tidak ditemukan.', 'bank_not_found');
        }

        $raw = $data['lines'] ?? [];
        if (! empty($data['dari_karyawan'])) {
            $raw = Employee::query()->where('status', 'aktif')->orderBy('id')->get()->map(fn ($e) => ['employee_id' => $e->id])->all();
        }
        if ($raw === []) {
            throw new HrException('Isi minimal satu baris karyawan atau set dari_karyawan = true.', 'no_lines');
        }

        $emps = Employee::query()->whereIn('id', array_column($raw, 'employee_id'))->get()->keyBy('id');
        $comps = SalaryComponent::query()->where('is_aktif', true)->get()->keyBy('id');
        $lines = [];
        $seen = [];
        foreach (array_values($raw) as $i => $l) {
            $n = $i + 1;
            $emp = $emps[(int) $l['employee_id']] ?? throw new HrException("Baris {$n}: karyawan tidak ditemukan.", 'employee_not_found');
            if ($emp->status !== 'aktif') {
                throw new HrException("Baris {$n}: karyawan nonaktif.", 'employee_inactive');
            }
            if (isset($seen[$emp->id])) {
                throw new HrException("Baris {$n}: karyawan dobel dalam satu dokumen.", 'duplicate_employee');
            }
            $seen[$emp->id] = true;

            $pokok = Money::round((string) ($l['gaji_pokok'] ?? $emp->gaji_pokok));
            $given = $l['components'] ?? null;
            $rows = [];
            if ($given === null) {
                foreach ($this->employees->componentsOf((int) $emp->id) as $cidK => $nom) {
                    $rows[] = ['component_id' => (int) $cidK, 'nominal' => (string) $nom];
                }
            } else {
                foreach ($given as $g) {
                    $rows[] = ['component_id' => (int) $g['component_id'], 'nominal' => $g['nominal'] ?? null];
                }
            }

            $tunj = '0';
            $pot = '0';
            $out = [];
            $dup = [];
            foreach ($rows as $r) {
                $c = $comps[$r['component_id']] ?? throw new HrException("Baris {$n}: komponen #{$r['component_id']} tidak ditemukan atau nonaktif.", 'component_invalid');
                if (isset($dup[$c->id])) {
                    throw new HrException("Baris {$n}: komponen {$c->kode} dobel.", 'duplicate_component');
                }
                $dup[$c->id] = true;
                if (in_array($c->tipe, ['tunjangan', 'potongan_lain'], true) && ! $c->akun_id) {
                    throw new HrException("Baris {$n}: komponen {$c->kode} belum punya akun.", 'account_required');
                }
                $nom = $r['nominal'] !== null ? Money::round((string) $r['nominal']) : '0';
                if (Money::cmp($nom, '0') <= 0) {
                    throw new HrException("Baris {$n}: nominal komponen {$c->kode} harus lebih dari 0.", 'component_amount');
                }
                $c->tipe === 'tunjangan' ? $tunj = Money::add($tunj, $nom) : $pot = Money::add($pot, $nom);
                $out[] = ['component_id' => (int) $c->id, 'nominal' => $nom];
            }
            $bersih = Money::sub(Money::add($pokok, $tunj), $pot);
            if (Money::cmp($bersih, '0') < 0) {
                throw new HrException("Baris {$n}: potongan melebihi penghasilan (bersih {$bersih}).", 'net_negative');
            }
            $lines[] = ['line_no' => $n, 'employee_id' => (int) $emp->id, 'gaji_pokok' => $pokok, 'total_tunjangan' => $tunj, 'total_potongan' => $pot, 'bersih' => $bersih, 'components' => $out];
        }

        $dobel = DB::table('payroll_run_lines as l')->join('payroll_runs as r', 'r.id', '=', 'l.payroll_run_id')
            ->where('r.company_id', $cid)->where('r.periode_gaji', $data['periode_gaji'])->where('r.status', '!=', 'void')
            ->when($exceptId, fn ($q) => $q->where('r.id', '!=', $exceptId))->whereIn('l.employee_id', array_keys($seen))->first(['r.nomor', 'r.id']);
        if ($dobel) {
            throw new HrException('Sebagian karyawan sudah punya gaji periode ' . $data['periode_gaji'] . ' di dokumen ' . ($dobel->nomor ?: '#' . $dobel->id) . '.', 'period_duplicate');
        }

        $pokokTot = '0';
        $tunjTot = '0';
        $potTot = '0';
        foreach ($lines as $l) {
            $pokokTot = Money::add($pokokTot, $l['gaji_pokok']);
            $tunjTot = Money::add($tunjTot, $l['total_tunjangan']);
            $potTot = Money::add($potTot, $l['total_potongan']);
        }
        $bruto = Money::add($pokokTot, $tunjTot);

        return [[
            'tanggal' => $tanggal, 'periode_gaji' => $data['periode_gaji'], 'tanggal_bayar' => $data['tanggal_bayar'] ?? null, 'rekening_pembayaran_id' => $rek,
            'total_bruto' => $bruto, 'total_potongan' => $potTot, 'total_bersih' => Money::sub($bruto, $potTot), 'memo' => $data['memo'] ?? null,
        ], $lines];
    }

    private function writeLines(PayrollRun $doc, array $lines): void
    {
        foreach ($lines as $l) {
            $comps = $l['components'];
            unset($l['components']);
            $line = PayrollRunLine::query()->create($l + ['company_id' => $doc->company_id, 'payroll_run_id' => $doc->getKey()]);
            foreach ($comps as $c) {
                DB::table('payroll_line_components')->insert($c + ['company_id' => $doc->company_id, 'payroll_line_id' => $line->getKey()]);
            }
        }
    }

    private function clearLines(int $runId): void
    {
        $ids = DB::table('payroll_run_lines')->where('payroll_run_id', $runId)->pluck('id');
        DB::table('payroll_line_components')->whereIn('payroll_line_id', $ids)->delete();
        DB::table('payroll_run_lines')->where('payroll_run_id', $runId)->delete();
    }
}
