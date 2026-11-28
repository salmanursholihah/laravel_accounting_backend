<?php

namespace App\Services\Integration;

use App\Models\User;
use App\Services\Accounting\Support\Money;
use App\Services\Platform\Tenancy\CurrentCompany;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** UC-64: buat link pembayaran Midtrans dari Faktur Penjualan Posted yang masih punya sisa tagihan. */
class PaymentLinkService
{
    public function __construct(private CurrentCompany $current, private IntegrationConfigService $cfg)
    {
    }

    public function create(int $invoiceId, User $user): array
    {
        $cid = $this->current->id();
        $inv = DB::table('sales_invoices')->where('company_id', $cid)->where('id', $invoiceId)->first()
            ?? throw new DomainException('Faktur penjualan tidak ditemukan.');
        if ($inv->status !== 'posted' || Money::cmp((string) $inv->sisa_tagihan, '0') <= 0) {
            throw new DomainException('Link pembayaran hanya untuk faktur Posted yang masih punya sisa tagihan.');
        }
        // satu link aktif per faktur: pakai ulang yang masih pending
        $open = DB::table('payment_gateway_transactions')->where('company_id', $cid)->where('provider', 'midtrans')
            ->where('sales_invoice_id', $invoiceId)->where('status', 'pending')->first();
        if ($open && $open->payment_url) {
            return $this->present($open);
        }

        $amount = Money::round((string) $inv->sisa_tagihan);
        $int = (int) round((float) $amount);
        if ($int < 1 || Money::cmp($amount, (string) $int) !== 0) {
            throw new DomainException('Midtrans hanya menerima nominal rupiah bulat; sisa tagihan faktur berpecahan.');
        }

        $contact = DB::table('contacts')->where('company_id', $cid)->where('id', $inv->contact_id)->first();
        $orderId = 'INV' . $invoiceId . '-' . strtoupper(Str::random(8));
        $pay = $this->cfg->adapter($cid)->createPayment($orderId, $int, [
            'first_name' => $contact->nama ?? null, 'email' => $contact->email ?? null, 'phone' => $contact->telepon ?? null,
        ], 'Faktur ' . ($inv->nomor ?? $invoiceId));

        $id = DB::table('payment_gateway_transactions')->insertGetId([
            'company_id' => $cid, 'provider' => 'midtrans', 'order_id' => $orderId, 'sales_invoice_id' => $invoiceId,
            'nominal' => $amount, 'status' => 'pending', 'payment_url' => $pay['payment_url'],
            'created_by' => $user->getKey(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->present(DB::table('payment_gateway_transactions')->find($id));
    }

    public function list(int $invoiceId): array
    {
        return DB::table('payment_gateway_transactions')->where('company_id', $this->current->id())->where('provider', 'midtrans')
            ->where('sales_invoice_id', $invoiceId)->orderByDesc('id')->get()->map(fn ($r) => $this->present($r))->all();
    }

    public function present(object $r): array
    {
        return ['id' => (int) $r->id, 'order_id' => $r->order_id, 'invoice_id' => (int) $r->sales_invoice_id, 'nominal' => (string) $r->nominal,
            'status' => $r->status, 'payment_url' => $r->payment_url, 'receipt_id' => $r->sales_receipt_id, 'error' => $r->error];
    }
}
