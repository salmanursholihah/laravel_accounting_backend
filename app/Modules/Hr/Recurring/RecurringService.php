<?php

namespace App\Modules\Hr\Recurring;

use App\Models\User;
use App\Modules\CashBank\Documents\ExpenseService;
use App\Modules\Hr\HrException;
use App\Modules\Hr\Models\RecurringTemplate;
use App\Modules\Hr\Payroll\PayrollService;
use App\Modules\Platform\Audit\AuditLogger;
use App\Modules\Purchasing\Invoices\PurchaseInvoiceService;
use App\Modules\Sales\Invoices\SalesInvoiceService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Transaksi Berulang (UC-12). Template menyimpan isi dokumen (template_json) dan jadwal. Tiap kali jatuh tempo sistem membuat DRAFT
 * (bukan posting) lewat service dokumennya, dengan tanggal = tanggal jadwal, sehingga hak, validasi, dan hitungan sama dengan input manual.
 * Idempoten: (template, tanggal_run) unik di recurring_runs. Satu template gagal tidak menghentikan yang lain; jadwalnya tidak maju
 * dan dicoba lagi di putaran berikutnya.
 */
class RecurringService
{
    public const TYPES = [
        'expense' => ExpenseService::class,
        'sales_invoice' => SalesInvoiceService::class,
        'purchase_invoice' => PurchaseInvoiceService::class,
        'payroll_run' => PayrollService::class,
    ];

    public function __construct(private AuditLogger $audit)
    {
    }

    public function rules(): array
    {
        return [
            'nama' => ['sometimes', 'string', 'max:120'], 'doc_type' => ['sometimes', 'in:' . implode(',', array_keys(self::TYPES))],
            'template' => ['sometimes', 'array'], 'frekuensi' => ['sometimes', 'in:harian,mingguan,bulanan,tahunan'], 'interval' => ['sometimes', 'integer', 'between:1,365'],
            'mulai' => ['sometimes', 'date'], 'selesai' => ['nullable', 'date'], 'status' => ['sometimes', 'in:aktif,jeda'],
        ];
    }

    public function list(array $f): array
    {
        $q = RecurringTemplate::query()->orderBy('run_berikut')->orderBy('id');
        if (! empty($f['status'])) {
            $q->where('status', $f['status']);
        }

        return ['data' => $q->limit(200)->get()->map(fn ($t) => $this->present($t, false))->values(), 'next_after_id' => null];
    }

    public function find(int $id): array
    {
        return $this->present(RecurringTemplate::query()->find($id) ?? throw HrException::notFound('Template berulang'), true);
    }

    public function create(array $d, User $user): array
    {
        foreach (['nama', 'doc_type', 'template', 'frekuensi', 'mulai'] as $f) {
            if (empty($d[$f])) {
                throw new HrException("Field {$f} wajib diisi.", 'required_field');
            }
        }
        $mulai = Carbon::parse($d['mulai'])->startOfDay();
        $selesai = ! empty($d['selesai']) ? Carbon::parse($d['selesai'])->startOfDay() : null;
        if ($selesai && $selesai->lt($mulai)) {
            throw new HrException('Tanggal selesai tidak boleh sebelum tanggal mulai.', 'date_range');
        }
        $t = RecurringTemplate::create([
            'nama' => $d['nama'], 'doc_type' => $d['doc_type'], 'template_json' => $this->cleanTemplate($d['template']), 'frekuensi' => $d['frekuensi'],
            'interval' => (int) ($d['interval'] ?? 1), 'mulai' => $mulai->toDateString(), 'selesai' => $selesai?->toDateString(), 'run_berikut' => $mulai->toDateString(),
            'status' => $d['status'] ?? 'aktif', 'created_by' => $user->getKey(), 'updated_by' => $user->getKey(),
        ]);
        $this->audit->log('recurring_template', (int) $t->getKey(), 'create', null, ['nama' => $t->nama, 'doc_type' => $t->doc_type]);

        return $this->present($t, true);
    }

    public function update(int $id, array $d, User $user): array
    {
        return DB::transaction(function () use ($id, $d, $user) {
            $t = RecurringTemplate::query()->lockForUpdate()->find($id) ?? throw HrException::notFound('Template berulang');
            if ($t->status === 'selesai' && ! isset($d['selesai'])) {
                throw new HrException('Template sudah selesai. Perpanjang tanggal selesai untuk mengaktifkannya lagi.', 'template_done');
            }
            $before = $t->only(['nama', 'frekuensi', 'interval', 'status', 'selesai']);
            foreach (['nama', 'doc_type', 'frekuensi', 'interval', 'status'] as $f) {
                if (array_key_exists($f, $d)) {
                    $t->{$f} = $d[$f];
                }
            }
            if (array_key_exists('template', $d)) {
                $t->template_json = $this->cleanTemplate($d['template']);
            }
            if (array_key_exists('selesai', $d)) {
                $t->selesai = $d['selesai'] ? Carbon::parse($d['selesai'])->toDateString() : null;
                if ($t->status === 'selesai' && (! $t->selesai || $t->run_berikut->lte(Carbon::parse($t->selesai)))) {
                    $t->status = 'aktif';
                }
            }
            if (isset($d['mulai']) && $t->terakhir_run === null) { // jadwal awal hanya boleh digeser sebelum pernah jalan
                $t->mulai = Carbon::parse($d['mulai'])->toDateString();
                $t->run_berikut = $t->mulai;
            }
            $t->updated_by = $user->getKey();
            $t->save();
            $this->audit->log('recurring_template', $id, 'update', $before, $t->only(array_keys($before)));

            return $this->present($t->refresh(), true);
        });
    }

    public function delete(int $id, User $user): void
    {
        $t = RecurringTemplate::query()->find($id) ?? throw HrException::notFound('Template berulang');
        $this->audit->log('recurring_template', $id, 'delete', $t->getAttributes(), null);
        DB::transaction(function () use ($t) {
            DB::table('recurring_runs')->where('template_id', $t->getKey())->delete();
            $t->delete();
        });
    }

    /** Jalankan semua kejatuhan tempo satu template sampai $asOf (maks $max putaran). @return list<array> hasil per tanggal */
    public function runDue(RecurringTemplate $t, Carbon $asOf, int $max = 12): array
    {
        $out = [];
        for ($i = 0; $i < $max; $i++) {
            $t->refresh();
            if ($t->status !== 'aktif' || $t->run_berikut->gt($asOf)) {
                break;
            }
            if ($t->selesai && $t->run_berikut->gt($t->selesai)) {
                $t->forceFill(['status' => 'selesai'])->save();
                break;
            }
            $run = $t->run_berikut->copy();
            $res = $this->generate($t, $run);
            $out[] = $res;
            if ($res['status'] !== 'ok') {
                break; // coba lagi di putaran berikutnya
            }
            $next = $this->advance($run, $t->frekuensi, (int) $t->interval, $t->mulai->day);
            $t->forceFill(['run_berikut' => $next->toDateString(), 'terakhir_run' => $run->toDateString(), 'status' => ($t->selesai && $next->gt($t->selesai)) ? 'selesai' : 'aktif'])->save();
        }

        return $out;
    }

    public static function advance(Carbon $d, string $frekuensi, int $interval, int $anchorDay): Carbon
    {
        $n = $d->copy();

        return match ($frekuensi) {
            'harian' => $n->addDays($interval),
            'mingguan' => $n->addWeeks($interval),
            'tahunan' => $n->addYearsNoOverflow($interval),
            default => tap($n->addMonthsNoOverflow($interval), fn ($x) => $x->day(min($anchorDay, $x->daysInMonth))),
        };
    }

    private function generate(RecurringTemplate $t, Carbon $run): array
    {
        $tgl = $run->toDateString();
        $done = DB::table('recurring_runs')->where('template_id', $t->getKey())->where('tanggal_run', $tgl)->where('status', 'ok')->first();
        if ($done) { // sudah pernah berhasil (mis. proses terhenti sebelum jadwal maju)
            return ['tanggal' => $tgl, 'status' => 'ok', 'dokumen_id' => $done->dokumen_hasil_id, 'dilewati' => true];
        }

        try {
            $user = User::query()->find($t->created_by) ?? throw new HrException('Pembuat template tidak ditemukan.', 'user_missing');
            $data = $t->template_json ?? [];
            $data['tanggal'] = $tgl;
            if ($t->doc_type === 'payroll_run') {
                $data['periode_gaji'] = $data['periode_gaji'] ?? $run->format('Y-m');
                $data['dari_karyawan'] = $data['dari_karyawan'] ?? true;
            }
            $svc = app(self::TYPES[$t->doc_type]);
            $doc = $svc->create($data, $user);
            $id = (int) $doc->getKey();
            $this->record($t, $tgl, 'ok', $id, null);

            return ['tanggal' => $tgl, 'status' => 'ok', 'dokumen_id' => $id];
        } catch (Throwable $e) {
            $this->record($t, $tgl, 'gagal', null, mb_substr($e->getMessage(), 0, 1000));

            return ['tanggal' => $tgl, 'status' => 'gagal', 'error' => $e->getMessage()];
        }
    }

    private function record(RecurringTemplate $t, string $tgl, string $status, ?int $docId, ?string $error): void
    {
        $row = ['dokumen_hasil_id' => $docId, 'status' => $status, 'error' => $error, 'updated_at' => now()];
        $n = DB::table('recurring_runs')->where('template_id', $t->getKey())->where('tanggal_run', $tgl)->update($row);
        if ($n === 0) {
            DB::table('recurring_runs')->insert($row + ['company_id' => $t->company_id, 'template_id' => $t->getKey(), 'tanggal_run' => $tgl, 'created_at' => now()]);
        }
    }

    /** Buang kunci yang diatur sistem (tanggal, nomor, status) supaya template hanya berisi isi dokumen. */
    private function cleanTemplate(array $tpl): array
    {
        unset($tpl['tanggal'], $tpl['nomor'], $tpl['status'], $tpl['version'], $tpl['id']);

        return $tpl;
    }

    private function present(RecurringTemplate $t, bool $detail): array
    {
        $out = ['id' => (int) $t->id, 'nama' => $t->nama, 'doc_type' => $t->doc_type, 'frekuensi' => $t->frekuensi, 'interval' => (int) $t->interval, 'mulai' => $t->mulai?->toDateString(),
            'selesai' => $t->selesai?->toDateString(), 'run_berikut' => $t->run_berikut?->toDateString(), 'terakhir_run' => $t->terakhir_run?->toDateString(), 'status' => $t->status];
        if ($detail) {
            $out['template'] = $t->template_json;
            $out['riwayat'] = DB::table('recurring_runs')->where('template_id', $t->getKey())->orderByDesc('tanggal_run')->limit(20)->get(['tanggal_run', 'status', 'dokumen_hasil_id', 'error'])->all();
        }

        return $out;
    }
}
