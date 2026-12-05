<?php

namespace App\Support\Web;

use App\Models\GoodsReceipt;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceLine;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\PurchaseReturn;
use App\Models\SalesDelivery;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceLine;
use App\Models\SalesOrder;
use App\Models\SalesOrderLine;
use App\Models\SalesQuotation;
use App\Models\SalesReturn;
use App\Services\Purchasing\Invoices\PurchaseInvoiceService;
use App\Services\Purchasing\Orders\PurchaseOrderService;
use App\Services\Purchasing\Receipts\GoodsReceiptService;
use App\Services\Purchasing\Returns\PurchaseReturnService;
use App\Services\Sales\Deliveries\SalesDeliveryService;
use App\Services\Sales\Invoices\SalesInvoiceService;
use App\Services\Sales\Orders\SalesOrderService;
use App\Services\Sales\Quotations\SalesQuotationService;
use App\Services\Sales\Returns\SalesReturnService;

/**
 * Peta dokumen Penjualan dan Pembelian yang dilayani satu controller Web (TradeDocumentController). Kunci = jenis dokumen
 * (sama dengan docType posting). Menambah dokumen header-baris baru cukup satu entri di sini, satu baris menu di Navigation.
 *
 * flow : 'open' = Draft -> Open -> Partial/Closed/Canceled (tanpa jurnal); 'post' = Draft -> Posting -> Void.
 * mode : 'free'   = baris bebas (barang/akun, qty, harga, diskon, pajak, gudang);
 *        'source' = dokumen turunan: pilih dokumen sumber dulu, lalu isi qty per baris sumber (Pengiriman, Penerimaan Barang, Retur).
 * fields: kolom header tambahan setelah Tanggal dan Kontak. type: date|text|number|select|checkbox; select.options = kunci lookup atau larik.
 */
final class TradeDocScreens
{
    private const KOREKSI = ['kurangi_piutang' => 'Kurangi piutang', 'kredit_pelanggan' => 'Jadikan kredit pelanggan'];

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return [
            'sales_quotation' => [
                'prefix' => 'penjualan/penawaran', 'fitur' => 'penawaran_penjualan', 'judul' => 'Penawaran Penjualan', 'side' => 'sales',
                'flow' => 'open', 'mode' => 'free', 'totals' => true, 'tax' => ['ppn', 'ppnbm'],
                'service' => SalesQuotationService::class, 'model' => SalesQuotation::class,
                'fields' => [
                    ['name' => 'berlaku_sampai', 'label' => 'Berlaku sampai', 'type' => 'date'],
                    ['name' => 'diskon', 'label' => 'Diskon header (Rp)', 'type' => 'number'],
                ],
                'show_extra' => [['berlaku_sampai', 'Berlaku sampai', 'date']],
            ],
            'sales_order' => [
                'prefix' => 'penjualan/pesanan', 'fitur' => 'pesanan_penjualan', 'judul' => 'Pesanan Penjualan', 'side' => 'sales',
                'flow' => 'open', 'mode' => 'free', 'totals' => true, 'tax' => ['ppn', 'ppnbm'],
                'service' => SalesOrderService::class, 'model' => SalesOrder::class,
                'fields' => [
                    ['name' => 'tanggal_kirim_diminta', 'label' => 'Tanggal kirim diminta', 'type' => 'date'],
                    ['name' => 'payment_term_id', 'label' => 'Syarat pembayaran', 'type' => 'select', 'options' => 'terms', 'placeholder' => '— Ikut pelanggan —'],
                    ['name' => 'salesperson_id', 'label' => 'Penjual (salesperson)', 'type' => 'select', 'options' => 'salespeople', 'placeholder' => '— Ikut pelanggan —'],
                    ['name' => 'diskon', 'label' => 'Diskon header (Rp)', 'type' => 'number'],
                ],
                'show_extra' => [['tanggal_kirim_diminta', 'Kirim diminta', 'date'], ['salesperson_id', 'Penjual', 'ref:salespeople']],
            ],
            'sales_delivery' => [
                'prefix' => 'penjualan/pengiriman-pesanan', 'fitur' => 'pengiriman_pesanan', 'judul' => 'Pengiriman Pesanan', 'side' => 'sales',
                'flow' => 'post', 'mode' => 'source', 'totals' => false, 'tax' => [],
                'service' => SalesDeliveryService::class, 'model' => SalesDelivery::class,
                'source' => [
                    'key' => 'sales_order_id', 'doc' => 'sales_order', 'model' => SalesOrder::class, 'label' => 'Pesanan Penjualan', 'statuses' => ['open', 'partial'],
                    'helper' => 'deliverable', 'no' => 'so_line_no', 'max' => 'qty_sisa', 'max_label' => 'Sisa kirim',
                    'info' => ['qty_pesanan' => 'Dipesan', 'qty_dikirim' => 'Terkirim'],
                    'line_model' => SalesOrderLine::class, 'line_fk' => 'so_line_id', 'qty_label' => 'Qty dikirim',
                ],
                'fields' => [
                    ['name' => 'gudang_asal_id', 'label' => 'Gudang asal', 'type' => 'select', 'options' => 'warehouses', 'placeholder' => '— Gudang bawaan —'],
                    ['name' => 'shipping_method_id', 'label' => 'Metode pengiriman', 'type' => 'select', 'options' => 'shipping', 'placeholder' => '— Tanpa metode —'],
                    ['name' => 'no_resi', 'label' => 'No. resi', 'type' => 'text', 'maxlength' => 80],
                ],
                'show_extra' => [['no_resi', 'No. resi', 'text'], ['status_faktur', 'Status tagihan', 'text']],
            ],
            'sales_invoice' => [
                'prefix' => 'penjualan/faktur', 'fitur' => 'faktur_penjualan', 'judul' => 'Faktur Penjualan', 'side' => 'sales',
                'flow' => 'post', 'mode' => 'free', 'totals' => true, 'tax' => ['ppn', 'ppnbm'],
                'service' => SalesInvoiceService::class, 'model' => SalesInvoice::class,
                'fields' => [
                    ['name' => 'payment_term_id', 'label' => 'Syarat pembayaran', 'type' => 'select', 'options' => 'terms', 'placeholder' => '— Ikut pelanggan —'],
                    ['name' => 'jatuh_tempo', 'label' => 'Jatuh tempo (manual)', 'type' => 'date', 'hint' => 'Kosongkan agar dihitung dari syarat pembayaran.'],
                    ['name' => 'salesperson_id', 'label' => 'Penjual (salesperson)', 'type' => 'select', 'options' => 'salespeople', 'placeholder' => '— Ikut pelanggan —'],
                    ['name' => 'sales_category_id', 'label' => 'Kategori penjualan', 'type' => 'select', 'options' => 'salescats', 'placeholder' => '— Tanpa kategori —'],
                    ['name' => 'shipping_method_id', 'label' => 'Pengiriman', 'type' => 'select', 'options' => 'shipping', 'placeholder' => '— Tanpa metode —'],
                    ['name' => 'fob_id', 'label' => 'FOB', 'type' => 'select', 'options' => 'fobs', 'placeholder' => '— Tanpa FOB —'],
                    ['name' => 'diskon', 'label' => 'Diskon header (Rp)', 'type' => 'number'],
                    ['name' => 'biaya_kirim', 'label' => 'Biaya kirim (Rp)', 'type' => 'number'],
                    ['name' => 'harga_termasuk_pajak', 'label' => 'Harga sudah termasuk pajak', 'type' => 'checkbox'],
                ],
                'show_extra' => [['jatuh_tempo', 'Jatuh tempo', 'date'], ['payment_term_id', 'Syarat pembayaran', 'ref:terms'], ['salesperson_id', 'Penjual', 'ref:salespeople'], ['sales_category_id', 'Kategori penjualan', 'ref:salescats'], ['shipping_method_id', 'Pengiriman', 'ref:shipping'], ['fob_id', 'FOB', 'ref:fobs'], ['total_dibayar', 'Sudah dibayar', 'money'], ['sisa_tagihan', 'Sisa tagihan', 'money'], ['status_pembayaran', 'Status pembayaran', 'text']],
            ],
            'sales_return' => [
                'prefix' => 'penjualan/retur', 'fitur' => 'retur_penjualan', 'judul' => 'Retur Penjualan', 'side' => 'sales',
                'flow' => 'post', 'mode' => 'source', 'totals' => true, 'tax' => [],
                'service' => SalesReturnService::class, 'model' => SalesReturn::class,
                'source' => [
                    'key' => 'sales_invoice_id', 'doc' => 'sales_invoice', 'model' => SalesInvoice::class, 'label' => 'Faktur Penjualan', 'statuses' => ['posted'],
                    'helper' => 'returnable', 'no' => 'line_no', 'max' => 'qty_bisa_diretur', 'max_label' => 'Bisa diretur',
                    'info' => ['qty_faktur' => 'Qty faktur'],
                    'line_model' => SalesInvoiceLine::class, 'line_fk' => 'source_line_id', 'qty_label' => 'Qty diretur',
                ],
                'fields' => [
                    ['name' => 'jenis_koreksi', 'label' => 'Cara koreksi', 'type' => 'select', 'options' => self::KOREKSI],
                    ['name' => 'alasan', 'label' => 'Alasan retur', 'type' => 'text', 'maxlength' => 500],
                ],
                'show_extra' => [['alasan', 'Alasan', 'text'], ['jenis_koreksi', 'Cara koreksi', 'koreksi']],
            ],
            'purchase_order' => [
                'prefix' => 'pembelian/pesanan', 'fitur' => 'pesanan_pembelian', 'judul' => 'Pesanan Pembelian', 'side' => 'purchase',
                'flow' => 'open', 'mode' => 'free', 'totals' => true, 'tax' => ['ppn'],
                'service' => PurchaseOrderService::class, 'model' => PurchaseOrder::class,
                'fields' => [
                    ['name' => 'tanggal_diharapkan', 'label' => 'Tanggal diharapkan', 'type' => 'date'],
                    ['name' => 'payment_term_id', 'label' => 'Syarat pembayaran', 'type' => 'select', 'options' => 'terms', 'placeholder' => '— Ikut pemasok —'],
                    ['name' => 'diskon', 'label' => 'Diskon header (Rp)', 'type' => 'number'],
                ],
                'show_extra' => [['tanggal_diharapkan', 'Diharapkan', 'date']],
            ],
            'goods_receipt' => [
                'prefix' => 'pembelian/penerimaan-barang', 'fitur' => 'penerimaan_barang', 'judul' => 'Penerimaan Barang', 'side' => 'purchase',
                'flow' => 'post', 'mode' => 'source', 'totals' => false, 'tax' => [],
                'service' => GoodsReceiptService::class, 'model' => GoodsReceipt::class,
                'source' => [
                    'key' => 'purchase_order_id', 'doc' => 'purchase_order', 'model' => PurchaseOrder::class, 'label' => 'Pesanan Pembelian', 'statuses' => ['open', 'partial'],
                    'helper' => 'receivable', 'no' => 'po_line_no', 'max' => 'qty_sisa', 'max_label' => 'Sisa terima',
                    'info' => ['qty_po' => 'Dipesan', 'qty_diterima' => 'Diterima'],
                    'line_model' => PurchaseOrderLine::class, 'line_fk' => 'po_line_id', 'qty_label' => 'Qty diterima',
                ],
                'fields' => [
                    ['name' => 'gudang_id', 'label' => 'Gudang tujuan', 'type' => 'select', 'options' => 'warehouses', 'placeholder' => '— Gudang bawaan —'],
                    ['name' => 'no_surat_jalan_pemasok', 'label' => 'No. surat jalan pemasok', 'type' => 'text', 'maxlength' => 80],
                ],
                'show_extra' => [['no_surat_jalan_pemasok', 'No. surat jalan', 'text']],
            ],
            'purchase_invoice' => [
                'prefix' => 'pembelian/faktur', 'fitur' => 'faktur_pembelian', 'judul' => 'Faktur Pembelian', 'side' => 'purchase',
                'flow' => 'post', 'mode' => 'free', 'totals' => true, 'tax' => ['ppn'],
                'service' => PurchaseInvoiceService::class, 'model' => PurchaseInvoice::class,
                'fields' => [
                    ['name' => 'no_faktur_pemasok', 'label' => 'No. faktur pemasok', 'type' => 'text', 'maxlength' => 80],
                    ['name' => 'no_faktur_pajak', 'label' => 'No. faktur pajak', 'type' => 'text', 'maxlength' => 50, 'hint' => 'Wajib bila ada PPN Masukan yang dikreditkan.'],
                    ['name' => 'payment_term_id', 'label' => 'Syarat pembayaran', 'type' => 'select', 'options' => 'terms', 'placeholder' => '— Ikut pemasok —'],
                    ['name' => 'diskon', 'label' => 'Diskon header (Rp)', 'type' => 'number'],
                    ['name' => 'harga_termasuk_pajak', 'label' => 'Harga sudah termasuk pajak', 'type' => 'checkbox'],
                    ['name' => 'dapat_dikreditkan', 'label' => 'PPN Masukan dapat dikreditkan', 'type' => 'checkbox', 'default' => true],
                ],
                'show_extra' => [['no_faktur_pemasok', 'No. faktur pemasok', 'text'], ['no_faktur_pajak', 'No. faktur pajak', 'text'], ['jatuh_tempo', 'Jatuh tempo', 'date'], ['sisa_tagihan', 'Sisa tagihan', 'money']],
            ],
            'purchase_return' => [
                'prefix' => 'pembelian/retur', 'fitur' => 'retur_pembelian', 'judul' => 'Retur Pembelian', 'side' => 'purchase',
                'flow' => 'post', 'mode' => 'source', 'totals' => true, 'tax' => [],
                'service' => PurchaseReturnService::class, 'model' => PurchaseReturn::class,
                'source' => [
                    'key' => 'purchase_invoice_id', 'doc' => 'purchase_invoice', 'model' => PurchaseInvoice::class, 'label' => 'Faktur Pembelian', 'statuses' => ['posted'],
                    'helper' => 'returnable', 'no' => 'line_no', 'max' => 'qty_bisa_diretur', 'max_label' => 'Bisa diretur',
                    'info' => ['qty_faktur' => 'Qty faktur'],
                    'line_model' => PurchaseInvoiceLine::class, 'line_fk' => 'source_line_id', 'qty_label' => 'Qty diretur',
                ],
                'fields' => [
                    ['name' => 'alasan', 'label' => 'Alasan retur', 'type' => 'text', 'maxlength' => 500],
                ],
                'show_extra' => [['alasan', 'Alasan', 'text']],
            ],
        ];
    }

    public static function get(string $doc): array
    {
        return self::all()[$doc] ?? abort(404);
    }

    /** Status yang valid untuk filter daftar menurut alur dokumen. @return array<string,string> */
    public static function statusLabels(string $flow): array
    {
        return $flow === 'open'
            ? ['draft' => 'Draft', 'open' => 'Open', 'partial' => 'Sebagian', 'closed' => 'Ditutup', 'canceled' => 'Dibatalkan']
            : ['draft' => 'Draft', 'pending_approval' => 'Menunggu persetujuan', 'posted' => 'Diposting', 'void' => 'Void'];
    }
}
