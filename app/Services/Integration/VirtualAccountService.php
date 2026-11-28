<?php

namespace App\Services\Integration;

use App\Models\User;
use App\Services\Accounting\Support\Money;
use App\Services\Platform\Tenancy\CurrentCompany;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * B18: tagihan Virtual Account dan QRIS Midtrans untuk Faktur Penjualan Posted. Memakai tabel payment_gateway_transactions
 * dan webhook yang sama dengan link pembayaran (B14), jadi pembayaran lunas otomatis menjadi Penerimaan Penjualan.
 * Nomor VA juga dicatat di virtual_accounts (daftar VA per pelanggan/bank beserta statusnya).
 */
class VirtualAccountService
{
    public const BANKS = ['bca' => 'BCA', 'bni' => 'BNI', 'bri' => 'BRI', 'permata' => 'Permata', 'cimb' => 'CIMB Niaga'];

    public const CHANNELS = ['va' => 'Virtual Account', 'qris' => 'QRIS'];

    public function __construct(private CurrentCompany $current, private IntegrationConfigService $cfg)
    {
    }

    public function create(int $invoiceId, string $channel, ?string $bank, User $user): object
    {
        if (! isset(self::CHANNELS[$channel])) {
            throw new DomainException('Jenis tagihan tidak dikenal.');
        }
        if ($channel === 'va' && ! isset(self::BANKS[(string) $bank])) {
            throw new DomainException('Pilih bank untuk Virtual Account.');
        }
        $bank = $channel === 'va' ? $bank : null;

        $cid = $this->current->id();
        $inv = DB::table('sales_invoices')->where('company_id', $cid)->where('id', $invoiceId)->first()
            ?? throw new DomainException('Faktur penjualan tidak ditemukan.');
        if ($inv->status !== 'posted' || Money::cmp((string) $inv->sisa_tagihan, '0') <= 0) {
            throw new DomainException('Tagihan hanya untuk faktur Posted yang masih punya sisa tagihan.');
        }

        // satu tagihan aktif per faktur dan jenis: pakai ulang yang masih pending dan belum kedaluwarsa
        $open = DB::table('payment_gateway_transactions')->where('company_id', $cid)->where('provider', 'midtrans')
            ->where('sales_invoice_id', $invoiceId)->where('status', 'pending')->where('channel', $channel)
            ->when($bank, fn ($q) => $q->where('bank', $bank))
            ->where(fn ($q) => $q->whereNull('kadaluarsa_pada')->orWhere('kadaluarsa_pada', '>', now()))->first();
        if ($open) {
            return $open;
        }

        $amount = Money::round((string) $inv->sisa_tagihan);
        $int = (int) round((float) $amount);
        if ($int < 1 || Money::cmp($amount, (string) $int) !== 0) {
            throw new DomainException('Midtrans hanya menerima nominal rupiah bulat; sisa tagihan faktur berpecahan.');
        }

        $contact = $inv->contact_id ? DB::table('contacts')->where('company_id', $cid)->where('id', $inv->contact_id)->first() : null;
        $orderId = 'INV' . $invoiceId . '-' . strtoupper(Str::random(8));
        $r = $this->cfg->adapter($cid)->charge($orderId, $int, $channel, $bank, [
            'first_name' => $contact->nama ?? null, 'email' => $contact->email ?? null, 'phone' => $contact->telepon ?? null,
        ], 'Faktur ' . ($inv->nomor ?? $invoiceId));

        return DB::transaction(function () use ($cid, $orderId, $invoiceId, $amount, $channel, $bank, $r, $inv, $user) {
            $id = DB::table('payment_gateway_transactions')->insertGetId([
                'company_id' => $cid, 'provider' => 'midtrans', 'order_id' => $orderId, 'sales_invoice_id' => $invoiceId,
                'nominal' => $amount, 'status' => 'pending', 'channel' => $channel, 'bank' => $r['bank'], 'va_number' => $r['va_number'],
                'qr_string' => $r['qr_string'], 'qr_url' => $r['qr_url'], 'kadaluarsa_pada' => $r['kadaluarsa'],
                'created_by' => $user->getKey(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($r['va_number']) {
                $va = DB::table('virtual_accounts')->where('provider', 'midtrans-' . $bank)->where('nomor_va', $r['va_number']);
                if ($va->exists()) {
                    $va->update(['company_id' => $cid, 'contact_id' => $inv->contact_id, 'status' => 'aktif', 'updated_by' => $user->getKey(), 'updated_at' => now()]);
                } else {
                    DB::table('virtual_accounts')->insert([
                        'company_id' => $cid, 'provider' => 'midtrans-' . $bank, 'nomor_va' => $r['va_number'], 'contact_id' => $inv->contact_id, 'status' => 'aktif',
                        'created_by' => $user->getKey(), 'created_at' => now(), 'updated_by' => $user->getKey(), 'updated_at' => now(),
                    ]);
                }
            }

            return DB::table('payment_gateway_transactions')->find($id);
        });
    }
}
