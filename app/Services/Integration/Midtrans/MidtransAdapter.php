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

    public function createPayment(string $orderId, int $grossAmount, array $customer, string $itemName, ?string $finishUrl = null): array
    {
        $base = $this->mode === 'live' ? 'https://app.midtrans.com' : 'https://app.sandbox.midtrans.com';
        $res = $this->http()->post($base . '/snap/v1/transactions', ($finishUrl ? ['callbacks' => ['finish' => $finishUrl]] : []) + [
            'transaction_details' => ['order_id' => $orderId, 'gross_amount' => $grossAmount],
            'customer_details' => array_filter($customer),
            'item_details' => [['id' => 'tagihan', 'price' => $grossAmount, 'quantity' => 1, 'name' => mb_substr($itemName, 0, 50)]],
        ]);
        if (! $res->successful() || ! $res->json('redirect_url')) {
            throw new DomainException('Midtrans menolak pembuatan link pembayaran (HTTP ' . $res->status() . ').');
        }

        return ['payment_url' => (string) $res->json('redirect_url'), 'token' => $res->json('token')];
    }

    /**
     * Core API /v2/charge untuk Virtual Account (bca, bni, bri, permata, cimb) atau QRIS. Midtrans bisa membalas HTTP 200 dengan
     * status_code 4xx di badan respons, jadi keberhasilan diperiksa dari status_code. Verifikasi format dengan dokumentasi terbaru.
     *
     * @return array{va_number:?string, bank:?string, qr_string:?string, qr_url:?string, kadaluarsa:?string, transaction_id:?string}
     */
    public function charge(string $orderId, int $grossAmount, string $channel, ?string $bank, array $customer, string $itemName): array
    {
        $base = $this->mode === 'live' ? 'https://api.midtrans.com' : 'https://api.sandbox.midtrans.com';
        $body = [
            'transaction_details' => ['order_id' => $orderId, 'gross_amount' => $grossAmount],
            'customer_details' => array_filter($customer),
            'item_details' => [['id' => 'tagihan', 'price' => $grossAmount, 'quantity' => 1, 'name' => mb_substr($itemName, 0, 50)]],
        ];
        if ($channel === 'qris') {
            $body += ['payment_type' => 'qris', 'qris' => ['acquirer' => 'gopay']];
        } elseif ($bank === 'permata') {
            $body += ['payment_type' => 'permata'];
        } else {
            $body += ['payment_type' => 'bank_transfer', 'bank_transfer' => ['bank' => (string) $bank]];
        }

        $res = $this->http()->post($base . '/v2/charge', $body);
        $code = (string) $res->json('status_code', '');
        if (! $res->successful() || $code === '' || $code[0] !== '2') {
            $why = (string) $res->json('status_message', 'HTTP ' . $res->status());
            throw new DomainException('Midtrans menolak pembuatan tagihan: ' . $why . '.');
        }

        $va = $bank === 'permata' ? $res->json('permata_va_number') : $res->json('va_numbers.0.va_number');
        $qrUrl = null;
        foreach ((array) $res->json('actions', []) as $a) {
            if (($a['name'] ?? '') === 'generate-qr-code') {
                $qrUrl = $a['url'] ?? null;
            }
        }
        if ($channel === 'qris' ? ! ($res->json('qr_string') || $qrUrl) : ! $va) {
            throw new DomainException('Midtrans tidak mengembalikan ' . ($channel === 'qris' ? 'kode QR' : 'nomor VA') . '. Pastikan channel aktif di akun Midtrans.');
        }

        return [
            'va_number' => $va ? (string) $va : null, 'bank' => $channel === 'va' ? $bank : null,
            'qr_string' => $res->json('qr_string'), 'qr_url' => $qrUrl,
            'kadaluarsa' => $res->json('expiry_time'), 'transaction_id' => $res->json('transaction_id'),
        ];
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
