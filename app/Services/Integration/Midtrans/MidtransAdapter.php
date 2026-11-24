<?php

namespace App\Services\Integration\Midtrans;

use App\Services\Integration\Contracts\PaymentGateway;
use DomainException;
use Illuminate\Support\Facades\Http;

/** Midtrans Snap. Verifikasi ulang endpoint dan format tanda tangan dengan dokumentasi Midtrans terbaru sebelum live. */
class MidtransAdapter implements PaymentGateway
{
    public function __construct(private string $serverKey, private string $mode = 'sandbox')
    {
    }

    private function http()
    {
        return Http::withBasicAuth($this->serverKey, '')->acceptJson()->timeout(15)->retry(2, 300, throw: false);
    }

    public function createPayment(string $orderId, int $grossAmount, array $customer, string $itemName): array
    {
        $base = $this->mode === 'live' ? 'https://app.midtrans.com' : 'https://app.sandbox.midtrans.com';
        $res = $this->http()->post($base . '/snap/v1/transactions', [
            'transaction_details' => ['order_id' => $orderId, 'gross_amount' => $grossAmount],
            'customer_details' => array_filter($customer),
            'item_details' => [['id' => 'tagihan', 'price' => $grossAmount, 'quantity' => 1, 'name' => mb_substr($itemName, 0, 50)]],
        ]);
        if (! $res->successful() || ! $res->json('redirect_url')) {
            throw new DomainException('Midtrans menolak pembuatan link pembayaran (HTTP ' . $res->status() . ').');
        }

        return ['payment_url' => (string) $res->json('redirect_url'), 'token' => $res->json('token')];
    }

    public function status(string $orderId): array
    {
        $base = $this->mode === 'live' ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
        $res = $this->http()->get($base . '/v2/' . rawurlencode($orderId) . '/status');
        if (! $res->successful()) {
            throw new DomainException('Gagal membaca status dari Midtrans (HTTP ' . $res->status() . ').');
        }

        return (array) $res->json();
    }

    public function validSignature(array $p): bool
    {
        $given = (string) ($p['signature_key'] ?? '');
        $calc = hash('sha512', ($p['order_id'] ?? '') . ($p['status_code'] ?? '') . ($p['gross_amount'] ?? '') . $this->serverKey);

        return $given !== '' && hash_equals($calc, $given);
    }
}
