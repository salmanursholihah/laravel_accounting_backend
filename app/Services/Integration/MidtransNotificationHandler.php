<?php

namespace App\Services\Integration;

use App\Models\User;
use App\Services\Accounting\Posting\PostingOrchestrator;
use App\Services\Accounting\Support\Money;
use App\Models\Company;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Sales\Receipts\SalesReceiptService;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

/** ALG-12: verifikasi tanda tangan, idempotensi, lalu Penerimaan Penjualan otomatis (ALG-06 + ALG-02). */
class MidtransNotificationHandler
{
    public function __construct(private CurrentCompany $current, private IntegrationConfigService $cfg)
    {
    }

    /** @return array{0:int,1:array} kode HTTP + isi */
    public function handle(array $p): array
    {
        $trx = DB::table('payment_gateway_transactions')->where('provider', 'midtrans')->where('order_id', (string) ($p['order_id'] ?? ''))->first();
        if (! $trx) {
            return [404, ['message' => 'order tidak dikenal']];
        }
        try {
            $adapter = $this->cfg->adapter((int) $trx->company_id);
        } catch (DomainException) {
            return [200, ['message' => 'integrasi nonaktif']];
        }
        if (! $adapter->validSignature($p)) {
            return [403, ['message' => 'tanda tangan tidak valid']];
        }

        return $this->process((int) $trx->company_id, $p, true);
    }

    /** Dipakai juga oleh sinkron manual (payload dari GET status Midtrans, tanda tangan sudah diverifikasi pemanggil). */
    public function process(int $companyId, array $p, bool $dedupe): array
    {
        $status = (string) ($p['transaction_status'] ?? '');
        $extId = (string) ($p['transaction_id'] ?? $p['order_id'] ?? '');
        $eventId = null;
        if ($dedupe) {
            try {
                $eventId = DB::table('webhook_events')->insertGetId([
                    'company_id' => $companyId, 'provider' => 'midtrans', 'external_id' => $extId, 'status_event' => $status,
                    'signature_valid' => true, 'status_proses' => 'received', 'payload' => json_encode($p),
                    'diterima_pada' => now(),
                ]);
            } catch (QueryException) {
                return [200, ['message' => 'sudah diproses']]; // notifikasi sama dikirim ulang
            }
        }

        $company = Company::query()->findOrFail($companyId);
        // Penerimaan diposting atas nama pembuat link pembayaran: keanggotaan aktifnya dipasang agar cek hak posting
        // tidak menolak (tanpa membership, PermissionChecker::grant() selalu null). Hak role-nya tetap berlaku.
        $creatorId = DB::table('payment_gateway_transactions')->where('company_id', $companyId)->where('provider', 'midtrans')
            ->where('order_id', (string) ($p['order_id'] ?? ''))->value('created_by');
        $actor = $creatorId ? User::query()->find($creatorId) : null;
        $result = $this->current->runAs($company, fn () => $this->apply($companyId, $p, $status), $actor);
        if ($eventId) {
            DB::table('webhook_events')->where('id', $eventId)->update(['status_proses' => $result === 'gagal' ? 'failed' : 'done', 'diproses_pada' => now()]);
        }

        return [200, ['message' => $result]];
    }

    private function apply(int $companyId, array $p, string $status): string
    {
        $paid = $status === 'settlement' || ($status === 'capture' && ($p['fraud_status'] ?? 'accept') === 'accept');
        $trx = DB::table('payment_gateway_transactions')->where('provider', 'midtrans')->where('order_id', $p['order_id'])->first();
        if (! $paid) {
            if (in_array($status, ['expire', 'cancel', 'deny'], true) && $trx->status === 'pending') {
                DB::table('payment_gateway_transactions')->where('id', $trx->id)->update(['status' => $status, 'metode' => $p['payment_type'] ?? null, 'updated_at' => now()]);
                $this->closeVa($trx, $status);
            }

            return 'status ' . $status;
        }

        try {
            DB::transaction(function () use ($trx, $p) {
                $t = DB::table('payment_gateway_transactions')->where('id', $trx->id)->lockForUpdate()->first();
                if ($t->status === 'paid') {
                    return;
                }
                if (Money::cmp(Money::round((string) ($p['gross_amount'] ?? '0')), (string) $t->nominal) !== 0) {
                    throw new DomainException('Nominal Midtrans tidak sama dengan nominal tagihan.');
                }
                $inv = DB::table('sales_invoices')->where('company_id', $t->company_id)->where('id', $t->sales_invoice_id)->lockForUpdate()->first();
                $cfg = $this->cfg->row((int) $t->company_id);
                $user = User::query()->find($t->created_by) ?? throw new DomainException('Pembuat link pembayaran tidak ditemukan.');

                $receipt = app(SalesReceiptService::class)->create([
                    'tanggal' => now('Asia/Jakarta')->toDateString(), 'contact_id' => (int) $inv->contact_id,
                    'rekening_id' => (int) $cfg->bank_account_id, 'nominal' => (string) $t->nominal,
                    'memo' => 'Midtrans ' . $t->order_id,
                    'allocations' => [['sales_invoice_id' => (int) $inv->id, 'nominal' => (string) $t->nominal]],
                ], $user);
                app(PostingOrchestrator::class)->post('sales_receipt', (int) $receipt->getKey(), $user);

                DB::table('payment_gateway_transactions')->where('id', $t->id)->update([
                    'status' => 'paid', 'sales_receipt_id' => $receipt->getKey(), 'metode' => $p['payment_type'] ?? null,
                    'payload_json' => json_encode($p), 'error' => null, 'updated_at' => now(),
                ]);
            });
        } catch (Throwable $e) {
            // uang sudah masuk di Midtrans tapi penerimaan gagal dibuat: tandai agar ditinjau/diulang, jangan hilang
            DB::table('payment_gateway_transactions')->where('id', $trx->id)->update([
                'status' => 'perlu_tinjauan', 'error' => mb_substr($e->getMessage(), 0, 500), 'payload_json' => json_encode($p), 'updated_at' => now(),
            ]);

            return 'gagal';
        }

        $this->closeVa($trx, 'paid');

        return 'lunas';
    }

    /** B18: VA Midtrans sekali pakai. Setelah lunas jadi nonaktif; kedaluwarsa/batal/ditolak jadi kedaluwarsa (tabel virtual_accounts). */
    private function closeVa(object $trx, string $status): void
    {
        $va = $trx->va_number ?? null;
        if (! $va) {
            return;
        }
        DB::table('virtual_accounts')->where('company_id', $trx->company_id)->where('nomor_va', $va)
            ->update(['status' => $status === 'paid' ? 'nonaktif' : 'kedaluwarsa', 'updated_at' => now()]);
    }
}
