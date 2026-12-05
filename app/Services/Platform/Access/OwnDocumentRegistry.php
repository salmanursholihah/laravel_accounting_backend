<?php

namespace App\Services\Platform\Access;

use Illuminate\Database\Eloquent\Model;

/** Model dokumen => fitur (hak). Sama dengan peta layar Web (TradeDocScreens, CashDocScreens, AllocDocScreens, StockDocScreens). */
final class OwnDocumentRegistry
{
    public const MAP = [
        \App\Models\SalesQuotation::class => 'penawaran_penjualan',
        \App\Models\SalesOrder::class => 'pesanan_penjualan',
        \App\Models\SalesDelivery::class => 'pengiriman_pesanan',
        \App\Models\SalesInvoice::class => 'faktur_penjualan',
        \App\Models\SalesReturn::class => 'retur_penjualan',
        \App\Models\PurchaseOrder::class => 'pesanan_pembelian',
        \App\Models\GoodsReceipt::class => 'penerimaan_barang',
        \App\Models\PurchaseInvoice::class => 'faktur_pembelian',
        \App\Models\PurchaseReturn::class => 'retur_pembelian',
        \App\Models\CashReceipt::class => 'penerimaan',
        \App\Models\CashPayment::class => 'pembayaran',
        \App\Models\Expense::class => 'pencatatan_beban',
        \App\Models\BankTransfer::class => 'transfer_bank',
        \App\Models\SupplierTransfer::class => 'transfer_pemasok',
        \App\Models\SalesReceipt::class => 'penerimaan_penjualan',
        \App\Models\PurchasePayment::class => 'pembayaran_pembelian',
        \App\Models\SalesDownPayment::class => 'uang_muka_penjualan',
        \App\Models\PurchaseDownPayment::class => 'uang_muka_pembelian',
        \App\Models\ItemRequest::class => 'permintaan_barang',
        \App\Models\StockTransfer::class => 'pemindahan_barang',
        \App\Models\StockAdjustment::class => 'penyesuaian_persediaan',
        \App\Models\StockOpnameOrder::class => 'perintah_stok_opname',
        \App\Models\StockOpnameResult::class => 'hasil_stok_opname',
        \App\Models\WorkOrder::class => 'pekerjaan_pesanan',
        \App\Models\WorkOrderAddition::class => 'penambahan_bahan_baku',
        \App\Models\PaymentOrder::class => 'perintah_pembayaran',
    ];

    /** Model dokumen untuk sebuah fitur, atau null bila fitur itu bukan dokumen. */
    public static function modelFor(string $fitur): ?string
    {
        static $flip = null;
        $flip ??= array_flip(self::MAP);

        return $flip[$fitur] ?? null;
    }

    public static function register(): void
    {
        foreach (self::MAP as $model => $fitur) {
            if (class_exists($model) && is_subclass_of($model, Model::class)) {
                $model::addGlobalScope(new OwnDocumentScope($fitur));
            }
        }
    }
}
