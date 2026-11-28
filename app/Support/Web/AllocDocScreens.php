<?php

namespace App\Support\Web;

use App\Models\PurchaseDownPayment;
use App\Models\PurchasePayment;
use App\Models\SalesDownPayment;
use App\Models\SalesReceipt;
use App\Services\Purchasing\DownPayments\PurchaseDownPaymentService;
use App\Services\Purchasing\Payments\PurchasePaymentService;
use App\Services\Sales\DownPayments\SalesDownPaymentService;
use App\Services\Sales\Receipts\SalesReceiptService;

/**
 * Peta dokumen alokasi (pola A) yang dilayani satu controller Web. Kunci = jenis dokumen (sama dengan docType posting).
 * kind 'alloc' = Penerimaan Penjualan / Pembayaran Pembelian (alokasi ke faktur terbuka); kind 'dp' = Uang Muka (opsional terkait pesanan).
 * Dokumen alokasi baru = satu entri di sini, satu baris menu.
 */
final class AllocDocScreens
{
    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return [
            'sales_receipt' => [
                'prefix' => 'penjualan/penerimaan-penjualan', 'fitur' => 'penerimaan_penjualan', 'judul' => 'Penerimaan Penjualan', 'kind' => 'alloc',
                'service' => SalesReceiptService::class, 'model' => SalesReceipt::class, 'party' => 'customers',
                'bank_label' => 'Setor ke rekening', 'bank_col' => 'rekening_penerimaan_id', 'bank_input' => 'rekening_id',
                'invoice_table' => 'sales_invoices', 'alloc_key' => 'sales_invoice_id', 'party_label' => 'Pelanggan',
            ],
            'purchase_payment' => [
                'prefix' => 'pembelian/pembayaran-pembelian', 'fitur' => 'pembayaran_pembelian', 'judul' => 'Pembayaran Pembelian', 'kind' => 'alloc',
                'service' => PurchasePaymentService::class, 'model' => PurchasePayment::class, 'party' => 'suppliers',
                'bank_label' => 'Bayar dari rekening', 'bank_col' => 'rekening_pembayaran_id', 'bank_input' => 'rekening_id',
                'invoice_table' => 'purchase_invoices', 'alloc_key' => 'purchase_invoice_id', 'party_label' => 'Pemasok',
            ],
            'sales_down_payment' => [
                'prefix' => 'penjualan/uang-muka', 'fitur' => 'uang_muka_penjualan', 'judul' => 'Uang Muka Penjualan', 'kind' => 'dp',
                'service' => SalesDownPaymentService::class, 'model' => SalesDownPayment::class, 'party' => 'customers',
                'bank_label' => 'Setor ke rekening', 'bank_col' => 'rekening_penerimaan_id', 'bank_input' => 'rekening_penerimaan_id',
                'order_table' => 'sales_orders', 'order_col' => 'sales_order_id', 'order_label' => 'Pesanan Penjualan', 'party_label' => 'Pelanggan',
            ],
            'purchase_down_payment' => [
                'prefix' => 'pembelian/uang-muka', 'fitur' => 'uang_muka_pembelian', 'judul' => 'Uang Muka Pembelian', 'kind' => 'dp',
                'service' => PurchaseDownPaymentService::class, 'model' => PurchaseDownPayment::class, 'party' => 'suppliers',
                'bank_label' => 'Bayar dari rekening', 'bank_col' => 'rekening_pembayaran_id', 'bank_input' => 'rekening_pembayaran_id',
                'order_table' => 'purchase_orders', 'order_col' => 'purchase_order_id', 'order_label' => 'Pesanan Pembelian', 'party_label' => 'Pemasok',
            ],
        ];
    }

    public static function get(string $doc): array
    {
        return self::all()[$doc] ?? abort(404);
    }
}
