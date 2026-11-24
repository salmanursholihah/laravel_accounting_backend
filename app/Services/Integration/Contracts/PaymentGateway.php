<?php

namespace App\Services\Integration\Contracts;

/** Adapter umum payment gateway (Tahap 8 bagian 10). Tiap penyedia = satu implementasi. */
interface PaymentGateway
{
    /** @return array{payment_url:string, token:?string} */
    public function createPayment(string $orderId, int $grossAmount, array $customer, string $itemName): array;

    /** Status transaksi dari sisi penyedia (untuk pencocokan ulang). */
    public function status(string $orderId): array;

    /** Tanda tangan notifikasi sah? */
    public function validSignature(array $payload): bool;
}
