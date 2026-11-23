<?php

namespace App\Modules\Sales\Commission;

use App\Models\User;
use App\Modules\Accounting\Support\Money;
use App\Modules\Platform\Audit\AuditLogger;
use App\Modules\Sales\Models\CommissionRecord;
use App\Modules\Sales\Models\CommissionRule;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesTarget;
use Illuminate\Support\Facades\DB;

/**
 * Komisi Penjual dan Target Penjualan (UC-37). Dibaca dari Faktur Penjualan Posted; tidak membuat jurnal.
 * Komisi dihitung lewat tombol hitung (idempoten, satu catatan per faktur), supaya aturan "saat lunas" dinilai pada saat dihitung.
 */
class CommissionService
{
    public function __construct(private AuditLogger $audit)
    {
    }

    /** @return array{dibuat:int, menunggu_lunas:int, tanpa_aturan:int, di_void:int} */
    public function calculate(string $dari, string $sampai, User $user): array
    {
        return DB::transaction(function () use ($dari, $sampai, $user) {
            $res = ['dibuat' => 0, 'menunggu_lunas' => 0, 'tanpa_aturan' => 0, 'di_void' => 0];
            $rules = CommissionRule::query()->where('is_aktif', true)->get();

            // faktur yang sudah dihitung lalu di-void: catatan ikut void
            $voided = CommissionRecord::query()->where('status', 'terhitung')->whereBetween('tanggal', [$dari, $sampai])
                ->whereIn('sales_invoice_id', SalesInvoice::query()->where('status', 'void')->select('id'))->get();
            foreach ($voided as $r) {
                $r->forceFill(['status' => 'void'])->save();
                $res['di_void']++;
            }

            $invoices = SalesInvoice::query()->where('status', 'posted')->whereBetween('tanggal', [$dari, $sampai])->whereNotNull('salesperson_id')
                ->whereNotIn('id', CommissionRecord::query()->select('sales_invoice_id'))->orderBy('id')->get();

            foreach ($invoices as $inv) {
                $tgl = $inv->tanggal->toDateString();
                $cand = $rules->filter(fn ($r) => ($r->salesperson_id === null || (int) $r->salesperson_id === (int) $inv->salesperson_id)
                    && ($r->berlaku_dari === null || $r->berlaku_dari->toDateString() <= $tgl)
                    && ($r->berlaku_sampai === null || $r->berlaku_sampai->toDateString() >= $tgl));
                // aturan khusus penjual menang atas aturan umum
                $rule = $cand->first(fn ($r) => $r->salesperson_id !== null) ?? $cand->first();
                if (! $rule) {
                    $res['tanpa_aturan']++;

                    continue;
                }
                if ($rule->saat === 'lunas' && bccomp((string) $inv->sisa_tagihan, '0', 4) > 0) {
                    $res['menunggu_lunas']++;

                    continue;
                }
                $dasar = Money::round((string) $inv->{$rule->dasar});
                CommissionRecord::create([
                    'sales_invoice_id' => $inv->getKey(), 'salesperson_id' => $inv->salesperson_id, 'commission_rule_id' => $rule->getKey(), 'tanggal' => $tgl,
                    'dasar_nominal' => $dasar, 'persen' => (string) $rule->persen,
                    'nominal' => Money::round(Money::div(Money::mul($dasar, (string) $rule->persen), '100')), 'status' => 'terhitung',
                ]);
                $res['dibuat']++;
            }
            $this->audit->log('commission', 0, 'calculate', null, $res + ['dari' => $dari, 'sampai' => $sampai], null, null, (int) $user->getKey());

            return $res;
        });
    }

    public function summary(string $dari, string $sampai, ?int $salespersonId): array
    {
        $q = CommissionRecord::query()->where('status', 'terhitung')->whereBetween('tanggal', [$dari, $sampai]);
        if ($salespersonId) {
            $q->where('salesperson_id', $salespersonId);
        }
        $per = [];
        foreach ($q->get() as $r) {
            $p = &$per[$r->salesperson_id];
            $p ??= ['salesperson_id' => (int) $r->salesperson_id, 'jumlah_faktur' => 0, 'dasar' => '0', 'komisi' => '0'];
            $p['jumlah_faktur']++;
            $p['dasar'] = Money::add($p['dasar'], (string) $r->dasar_nominal);
            $p['komisi'] = Money::add($p['komisi'], (string) $r->nominal);
            unset($p);
        }
        $rows = array_values(array_map(fn ($p) => ['dasar' => Money::round($p['dasar']), 'komisi' => Money::round($p['komisi'])] + $p, $per));

        return ['periode' => ['dari' => $dari, 'sampai' => $sampai], 'per_penjual' => $rows, 'total_komisi' => Money::round(Money::sum(array_column($rows, 'komisi')))];
    }

    public function achievement(SalesTarget $t): array
    {
        $q = SalesInvoice::query()->where('status', 'posted')->whereBetween('tanggal', [$t->periode_awal->toDateString(), $t->periode_akhir->toDateString()]);
        if ($t->salesperson_id) {
            $q->where('salesperson_id', $t->salesperson_id);
        }
        $real = Money::round(Money::sum($q->pluck($t->dasar)->map(fn ($v) => (string) $v)));
        $target = (string) $t->nilai_target;
        $persen = Money::cmp($target, '0') > 0 ? Money::round(Money::mul(Money::div($real, $target), '100'), 2) : '0.00';

        return [
            'target_id' => (int) $t->id, 'nama' => $t->nama, 'salesperson_id' => $t->salesperson_id, 'dasar' => $t->dasar,
            'periode' => ['dari' => $t->periode_awal->toDateString(), 'sampai' => $t->periode_akhir->toDateString()],
            'nilai_target' => Money::round($target), 'realisasi' => $real, 'persen' => $persen,
            'sisa' => Money::round(Money::cmp($real, $target) >= 0 ? '0' : Money::sub($target, $real)),
            'status' => Money::cmp($real, $target) >= 0 ? 'Tercapai' : 'Berjalan',
        ];
    }

    /** Tetapkan penjual sebuah faktur (metadata, bukan perubahan akuntansi). Ditolak bila komisi faktur sudah dihitung. */
    public function assignSalesperson(int $invoiceId, ?int $contactId, User $user): SalesInvoice
    {
        return DB::transaction(function () use ($invoiceId, $contactId, $user) {
            $inv = SalesInvoice::query()->lockForUpdate()->findOrFail($invoiceId);
            if ($inv->status !== 'posted') {
                throw new \DomainException('Penjual hanya bisa ditetapkan pada faktur berstatus Posted.');
            }
            if (CommissionRecord::query()->where('sales_invoice_id', $inv->getKey())->where('status', 'terhitung')->exists()) {
                throw new \DomainException('Komisi faktur ini sudah dihitung; penjual tidak bisa diubah.');
            }
            if ($contactId !== null && ! DB::table('contacts')->where('company_id', $inv->company_id)->where('id', $contactId)->where('is_aktif', true)->exists()) {
                throw new \DomainException('Kontak penjual tidak ditemukan atau nonaktif.');
            }
            $before = $inv->salesperson_id;
            $inv->forceFill(['salesperson_id' => $contactId])->save();
            $this->audit->log('sales_invoice', (int) $inv->getKey(), 'set_salesperson', ['salesperson_id' => $before], ['salesperson_id' => $contactId], null, null, (int) $user->getKey());

            return $inv;
        });
    }
}
