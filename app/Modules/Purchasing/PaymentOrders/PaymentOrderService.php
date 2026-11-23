<?php

namespace App\Modules\Purchasing\PaymentOrders;

use App\Models\User;
use App\Modules\Accounting\Support\DraftService;
use App\Modules\Accounting\Support\Money;
use App\Modules\Purchasing\Models\PaymentOrder;
use App\Modules\Purchasing\Models\PaymentOrderLine;
use App\Modules\Purchasing\Payments\PurchasePaymentService;
use App\Modules\Stock\StockException;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Perintah Pembayaran (UC-43): daftar tagihan yang dijadwalkan dibayar. Tidak ada jurnal. Eksekusi membuat satu DRAFT
 * Pembayaran Pembelian per pemasok (alokasi manual per faktur); Posting tetap lewat Pembayaran Pembelian.
 */
class PaymentOrderService extends DraftService
{
    public function rules(): array
    {
        return [
            'tanggal_rencana' => ['required', 'date'],
            'rekening_id' => ['nullable', 'integer'],
            'memo' => ['nullable', 'string', 'max:500'],
            'version' => ['sometimes', 'integer', 'min:1'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.purchase_invoice_id' => ['required', 'integer'],
            'lines.*.nominal' => ['required', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
        ];
    }

    public function docType(): string
    {
        return 'payment_order';
    }

    protected function model(): string
    {
        return PaymentOrder::class;
    }

    protected function lineModel(): ?string
    {
        return PaymentOrderLine::class;
    }

    protected function lineFk(): ?string
    {
        return 'payment_order_id';
    }

    protected function relation(): ?string
    {
        return 'lines';
    }

    protected function dateColumn(): string
    {
        return 'tanggal_rencana';
    }

    protected function prepare(array $d, User $user, ?Model $existing): array
    {
        $cid = $this->current->id();
        if (! empty($d['rekening_id']) && ! DB::table('bank_accounts')->where('company_id', $cid)->where('id', (int) $d['rekening_id'])->exists()) {
            throw StockException::invalid('Rekening kas/bank tidak ditemukan.', 'bank_not_found');
        }

        $lines = [];
        $seen = [];
        foreach (array_values($d['lines'] ?? []) as $i => $l) {
            $n = $i + 1;
            $id = (int) $l['purchase_invoice_id'];
            if (isset($seen[$id])) {
                throw StockException::invalid("Baris {$n}: faktur sudah ada di baris lain.", 'dup_invoice');
            }
            $seen[$id] = true;
            $inv = DB::table('purchase_invoices')->where('company_id', $cid)->where('id', $id)->first();
            if (! $inv || $inv->status !== 'posted') {
                throw StockException::invalid("Baris {$n}: faktur pembelian tidak ditemukan atau belum diposting.", 'invoice_not_open');
            }
            $nominal = bcadd((string) $l['nominal'], '0', 4);
            if (bccomp($nominal, '0', 4) <= 0 || bccomp($nominal, (string) $inv->sisa_tagihan, 4) > 0) {
                throw StockException::invalid("Baris {$n}: nominal harus lebih dari 0 dan tidak melebihi sisa tagihan {$inv->sisa_tagihan}.", 'bad_nominal');
            }
            $lines[] = ['purchase_invoice_id' => $id, 'contact_id' => (int) $inv->contact_id, 'nominal' => $nominal];
        }
        if ($lines === []) {
            throw StockException::invalid('Dokumen harus punya minimal satu baris.', 'no_lines');
        }

        return [[
            'tanggal_rencana' => Carbon::parse($d['tanggal_rencana'])->toDateString(),
            'rekening_id' => ! empty($d['rekening_id']) ? (int) $d['rekening_id'] : null, 'memo' => $d['memo'] ?? null,
        ], $lines];
    }

    public function open(int $id, User $user): Model
    {
        return $this->move($id, ['draft'], 'open', $user, 'open', [], true);
    }

    public function cancel(int $id, string $reason, User $user): Model
    {
        return $this->move($id, ['open'], 'canceled', $user, 'cancel', ['alasan_batal' => $reason]);
    }

    /** Menyusun Draft Pembayaran Pembelian per pemasok. Semua atau tidak sama sekali. */
    public function execute(int $id, User $user): Model
    {
        return DB::transaction(function () use ($id, $user) {
            $doc = PaymentOrder::query()->lockForUpdate()->findOrFail($id)->load('lines');
            if ($doc->status !== 'open') {
                throw StockException::invalid('Hanya Perintah Pembayaran berstatus Open yang bisa dieksekusi.', 'not_open');
            }
            if (! $doc->rekening_id) {
                throw StockException::invalid('Isi rekening pembayaran sebelum eksekusi.', 'no_account');
            }

            $payments = app(PurchasePaymentService::class);
            foreach ($doc->lines->groupBy('contact_id') as $contactId => $rows) {
                $payment = $payments->create([
                    'tanggal' => $doc->tanggal_rencana->toDateString(), 'contact_id' => (int) $contactId, 'rekening_id' => (int) $doc->rekening_id,
                    'nominal' => Money::round(Money::sum($rows->pluck('nominal')->map(fn ($v) => (string) $v))),
                    'memo' => 'Perintah Pembayaran ' . $doc->nomor,
                    'allocations' => $rows->map(fn ($r) => ['purchase_invoice_id' => (int) $r->purchase_invoice_id, 'nominal' => (string) $r->nominal])->values()->all(),
                ], $user);
                foreach ($rows as $r) {
                    $r->forceFill(['purchase_payment_id' => $payment->getKey()])->save();
                }
            }

            $doc->forceFill(['status' => 'executed', 'dieksekusi_pada' => now(), 'version' => (int) $doc->version + 1, 'updated_by' => $user->getKey()])->save();
            $this->audit->log($this->docType(), (int) $doc->getKey(), 'execute', ['status' => 'open'], ['status' => 'executed'], null, null, (int) $user->getKey());

            return $doc->load('lines');
        });
    }
}
