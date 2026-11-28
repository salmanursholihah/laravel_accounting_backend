<?php

namespace App\Support\Web;

use App\Models\ItemRequest;
use App\Models\PaymentOrder;
use App\Models\StockAdjustment;
use App\Models\StockOpnameOrder;
use App\Models\StockOpnameResult;
use App\Models\StockTransfer;
use App\Models\WorkOrder;
use App\Models\WorkOrderAddition;
use App\Services\Purchasing\PaymentOrders\PaymentOrderService;
use App\Services\Stock\Adjustments\StockAdjustmentService;
use App\Services\Stock\ItemRequests\ItemRequestService;
use App\Services\Stock\Opname\OpnameOrderService;
use App\Services\Stock\Opname\OpnameResultService;
use App\Services\Stock\Transfers\StockTransferService;
use App\Services\Stock\WorkOrders\WorkOrderAdditionService;
use App\Services\Stock\WorkOrders\WorkOrderService;

/**
 * Peta dokumen header-baris Persediaan (dan Perintah Pembayaran) yang dilayani satu controller Web (StockDocumentController).
 * Kunci = jenis dokumen (sama dengan docType posting). Dokumen header-baris berikutnya = satu entri di sini + satu baris menu.
 *
 * flow  : 'open'  = Draft -> Open -> Tutup/Batal/Eksekusi (tanpa jurnal); 'post' = Draft -> Posting -> Void;
 *         'order' = Perintah Stok Opname (dibuat langsung berstatus berjalan; hanya bisa dibatalkan).
 * mode  : 'lines'  = baris bebas lewat x-form.lines; 'order' = formulir snapshot opname; 'opname' = Hasil Stok Opname (pilih Perintah, isi qty fisik).
 * date  : kolom tanggal dokumen ('tanggal' atau 'tanggal_rencana').
 * fields: kolom header setelah tanggal. type: date|text|number|select; select.options = kunci lookup (warehouses|items|bank|work_orders|opname_orders|purchase_invoices) atau larik.
 * columns: kolom baris untuk x-form.lines (key sama dengan nama kolom di tabel baris).
 * show / line_show / index: [kolom, label, tipe, tambahan]. Tipe: text|date|money|qty|bool|lookup(tambahan = kunci lookup)|ref(tambahan = [model, route])|invoice.
 */
final class StockDocScreens
{
    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        $item = ['key' => 'item_id', 'label' => 'Barang', 'type' => 'select', 'options' => 'items', 'placeholder' => '— Pilih barang —', 'width' => '16rem'];
        $qty = ['key' => 'qty', 'label' => 'Qty', 'type' => 'number', 'width' => '7rem'];
        $desc = ['key' => 'deskripsi', 'label' => 'Deskripsi', 'type' => 'text'];
        $wh = ['key' => 'warehouse_id', 'label' => 'Gudang', 'type' => 'select', 'options' => 'warehouses', 'placeholder' => '— Pilih gudang —', 'width' => '12rem'];

        return [
            'item_request' => [
                'prefix' => 'persediaan/permintaan-barang', 'fitur' => 'permintaan_barang', 'judul' => 'Permintaan Barang',
                'flow' => 'open', 'mode' => 'lines', 'date' => 'tanggal', 'actions' => ['close', 'cancel'],
                'service' => ItemRequestService::class, 'model' => ItemRequest::class, 'lines_key' => 'lines', 'lines_rel' => 'lines',
                'statuses' => ['draft' => 'Draft', 'open' => 'Open', 'closed' => 'Ditutup', 'canceled' => 'Dibatalkan'],
                'fields' => [
                    ['name' => 'kebutuhan_tanggal', 'label' => 'Dibutuhkan pada', 'type' => 'date'],
                    ['name' => 'warehouse_id', 'label' => 'Gudang tujuan', 'type' => 'select', 'options' => 'warehouses', 'placeholder' => '— Tanpa gudang —'],
                    ['name' => 'keterangan', 'label' => 'Keterangan', 'type' => 'text', 'maxlength' => 500],
                ],
                'columns' => [$item, $qty, $desc],
                'show' => [['kebutuhan_tanggal', 'Dibutuhkan pada', 'date'], ['warehouse_id', 'Gudang tujuan', 'lookup', 'warehouses'], ['keterangan', 'Keterangan', 'text']],
                'line_show' => [['item_id', 'Barang', 'lookup', 'items'], ['deskripsi', 'Deskripsi', 'text'], ['qty', 'Qty', 'qty'], ['qty_dipenuhi', 'Terpenuhi', 'qty']],
                'index' => [['warehouse_id', 'Gudang', 'lookup', 'warehouses']],
            ],
            'stock_transfer' => [
                'prefix' => 'persediaan/pemindahan-barang', 'fitur' => 'pemindahan_barang', 'judul' => 'Pemindahan Barang',
                'flow' => 'post', 'mode' => 'lines', 'date' => 'tanggal',
                'service' => StockTransferService::class, 'model' => StockTransfer::class, 'lines_key' => 'lines', 'lines_rel' => 'lines',
                'statuses' => ['draft' => 'Draft', 'pending_approval' => 'Menunggu persetujuan', 'posted' => 'Diposting', 'void' => 'Void'],
                'fields' => [
                    ['name' => 'gudang_asal_id', 'label' => 'Gudang asal', 'type' => 'select', 'options' => 'warehouses', 'placeholder' => '— Pilih gudang asal —'],
                    ['name' => 'gudang_tujuan_id', 'label' => 'Gudang tujuan', 'type' => 'select', 'options' => 'warehouses', 'placeholder' => '— Pilih gudang tujuan —'],
                    ['name' => 'memo', 'label' => 'Memo', 'type' => 'text', 'maxlength' => 500],
                ],
                'columns' => [$item, $qty, $desc],
                'show' => [['gudang_asal_id', 'Gudang asal', 'lookup', 'warehouses'], ['gudang_tujuan_id', 'Gudang tujuan', 'lookup', 'warehouses'], ['memo', 'Memo', 'text']],
                'line_show' => [['item_id', 'Barang', 'lookup', 'items'], ['deskripsi', 'Deskripsi', 'text'], ['qty', 'Qty', 'qty'], ['harga_satuan', 'HPP asal', 'money'], ['nilai', 'Nilai', 'money']],
                'index' => [['gudang_asal_id', 'Asal', 'lookup', 'warehouses'], ['gudang_tujuan_id', 'Tujuan', 'lookup', 'warehouses']],
            ],
            'stock_adjustment' => [
                'prefix' => 'persediaan/penyesuaian', 'fitur' => 'penyesuaian_persediaan', 'judul' => 'Penyesuaian Persediaan',
                'flow' => 'post', 'mode' => 'lines', 'date' => 'tanggal',
                'service' => StockAdjustmentService::class, 'model' => StockAdjustment::class, 'lines_key' => 'lines', 'lines_rel' => 'lines',
                'statuses' => ['draft' => 'Draft', 'pending_approval' => 'Menunggu persetujuan', 'posted' => 'Diposting', 'void' => 'Void'],
                'fields' => [
                    ['name' => 'warehouse_id', 'label' => 'Gudang', 'type' => 'select', 'options' => 'warehouses', 'placeholder' => '— Pilih gudang —'],
                    ['name' => 'alasan', 'label' => 'Alasan penyesuaian', 'type' => 'text', 'maxlength' => 500],
                    ['name' => 'memo', 'label' => 'Memo', 'type' => 'text', 'maxlength' => 500],
                ],
                'columns' => [
                    $item,
                    ['key' => 'qty_selisih', 'label' => 'Selisih qty (+/-)', 'type' => 'number', 'width' => '8rem'],
                    ['key' => 'harga_satuan', 'label' => 'Harga satuan (selisih +)', 'type' => 'number', 'width' => '10rem'],
                    $desc,
                ],
                'hint' => 'Selisih plus = stok masuk (harga satuan boleh diisi), selisih minus = stok keluar (memakai HPP rata-rata). Pakai titik untuk desimal.',
                'show' => [['warehouse_id', 'Gudang', 'lookup', 'warehouses'], ['alasan', 'Alasan', 'text'], ['memo', 'Memo', 'text']],
                'line_show' => [['item_id', 'Barang', 'lookup', 'items'], ['deskripsi', 'Deskripsi', 'text'], ['qty_selisih', 'Selisih qty', 'qty'], ['harga_satuan', 'Harga satuan', 'money']],
                'index' => [['warehouse_id', 'Gudang', 'lookup', 'warehouses']],
            ],
            'stock_opname_order' => [
                'prefix' => 'persediaan/perintah-opname', 'fitur' => 'perintah_stok_opname', 'judul' => 'Perintah Stok Opname',
                'flow' => 'order', 'mode' => 'order', 'date' => 'tanggal',
                'service' => OpnameOrderService::class, 'model' => StockOpnameOrder::class, 'lines_key' => 'lines', 'lines_rel' => 'lines',
                'statuses' => ['berjalan' => 'Berjalan', 'selesai' => 'Selesai', 'batal' => 'Dibatalkan'],
                'fields' => [],
                'show' => [['warehouse_id', 'Gudang', 'lookup', 'warehouses'], ['catatan', 'Catatan', 'text']],
                'line_show' => [['item_id', 'Barang', 'lookup', 'items'], ['qty_sistem', 'Qty sistem (snapshot)', 'qty']],
                'index' => [['warehouse_id', 'Gudang', 'lookup', 'warehouses']],
            ],
            'stock_opname_result' => [
                'prefix' => 'persediaan/hasil-opname', 'fitur' => 'hasil_stok_opname', 'judul' => 'Hasil Stok Opname',
                'flow' => 'post', 'mode' => 'opname', 'date' => 'tanggal',
                'service' => OpnameResultService::class, 'model' => StockOpnameResult::class, 'lines_key' => 'lines', 'lines_rel' => 'lines',
                'statuses' => ['draft' => 'Draft', 'pending_approval' => 'Menunggu persetujuan', 'posted' => 'Diposting', 'void' => 'Void'],
                'source' => ['key' => 'order_id', 'label' => 'Perintah Stok Opname', 'model' => StockOpnameOrder::class, 'route' => 'web.stockdoc.stock_opname_order.show'],
                'fields' => [['name' => 'memo', 'label' => 'Memo', 'type' => 'text', 'maxlength' => 500]],
                'show' => [['order_id', 'Perintah Stok Opname', 'ref', ['model' => StockOpnameOrder::class, 'route' => 'web.stockdoc.stock_opname_order.show']], ['warehouse_id', 'Gudang', 'lookup', 'warehouses'], ['memo', 'Memo', 'text']],
                'line_show' => [['item_id', 'Barang', 'lookup', 'items'], ['qty_sistem', 'Qty sistem', 'qty'], ['qty_fisik', 'Qty fisik', 'qty'], ['qty_selisih', 'Selisih', 'qty'], ['harga_satuan', 'Harga satuan', 'money']],
                'index' => [['warehouse_id', 'Gudang', 'lookup', 'warehouses']],
            ],
            'work_order' => [
                'prefix' => 'persediaan/pekerjaan-pesanan', 'fitur' => 'pekerjaan_pesanan', 'judul' => 'Pekerjaan Pesanan',
                'flow' => 'post', 'mode' => 'lines', 'date' => 'tanggal',
                'service' => WorkOrderService::class, 'model' => WorkOrder::class, 'lines_key' => 'materials', 'lines_rel' => 'materials',
                'statuses' => ['draft' => 'Draft', 'pending_approval' => 'Menunggu persetujuan', 'posted' => 'Diposting', 'void' => 'Void'],
                'fields' => [
                    ['name' => 'item_hasil_id', 'label' => 'Barang hasil', 'type' => 'select', 'options' => 'items', 'placeholder' => '— Pilih barang hasil —'],
                    ['name' => 'warehouse_hasil_id', 'label' => 'Gudang hasil', 'type' => 'select', 'options' => 'warehouses', 'placeholder' => '— Pilih gudang hasil —'],
                    ['name' => 'qty_rencana', 'label' => 'Qty rencana', 'type' => 'number'],
                    ['name' => 'memo', 'label' => 'Memo', 'type' => 'text', 'maxlength' => 500],
                ],
                'columns' => [$item, $wh, $qty, $desc],
                'heading' => 'Bahan baku',
                'hint' => 'Isi bahan baku yang dikeluarkan. Posting memindahkan nilai bahan ke Barang Dalam Proses; barang jadi masuk lewat Penyelesaian.',
                'show' => [['item_hasil_id', 'Barang hasil', 'lookup', 'items'], ['warehouse_hasil_id', 'Gudang hasil', 'lookup', 'warehouses'], ['qty_rencana', 'Qty rencana', 'qty'], ['is_selesai', 'Sudah selesai', 'bool'], ['tanggal_selesai', 'Tanggal selesai', 'date'], ['memo', 'Memo', 'text']],
                'line_show' => [['item_id', 'Bahan baku', 'lookup', 'items'], ['warehouse_id', 'Gudang', 'lookup', 'warehouses'], ['deskripsi', 'Deskripsi', 'text'], ['qty', 'Qty', 'qty'], ['nilai', 'Nilai', 'money']],
                'index' => [['item_hasil_id', 'Barang hasil', 'lookup', 'items']],
            ],
            'work_order_addition' => [
                'prefix' => 'persediaan/penambahan-bahan', 'fitur' => 'penambahan_bahan_baku', 'judul' => 'Penambahan Bahan Baku',
                'flow' => 'post', 'mode' => 'lines', 'date' => 'tanggal',
                'service' => WorkOrderAdditionService::class, 'model' => WorkOrderAddition::class, 'lines_key' => 'lines', 'lines_rel' => 'lines',
                'statuses' => ['draft' => 'Draft', 'pending_approval' => 'Menunggu persetujuan', 'posted' => 'Diposting', 'void' => 'Void'],
                'fields' => [
                    ['name' => 'work_order_id', 'label' => 'Pekerjaan Pesanan', 'type' => 'select', 'options' => 'work_orders', 'placeholder' => '— Pilih pekerjaan berjalan —', 'hint' => 'Hanya Pekerjaan Pesanan yang sudah diposting dan belum selesai.'],
                    ['name' => 'memo', 'label' => 'Memo', 'type' => 'text', 'maxlength' => 500],
                ],
                'columns' => [$item, $wh, $qty, $desc],
                'heading' => 'Bahan tambahan',
                'show' => [['work_order_id', 'Pekerjaan Pesanan', 'ref', ['model' => WorkOrder::class, 'route' => 'web.stockdoc.work_order.show']], ['memo', 'Memo', 'text']],
                'line_show' => [['item_id', 'Bahan baku', 'lookup', 'items'], ['warehouse_id', 'Gudang', 'lookup', 'warehouses'], ['deskripsi', 'Deskripsi', 'text'], ['qty', 'Qty', 'qty'], ['nilai', 'Nilai', 'money']],
                'index' => [],
            ],
            'payment_order' => [
                'prefix' => 'pembelian/perintah-pembayaran', 'fitur' => 'perintah_pembayaran', 'judul' => 'Perintah Pembayaran',
                'flow' => 'open', 'mode' => 'lines', 'date' => 'tanggal_rencana', 'date_label' => 'Tanggal rencana bayar', 'actions' => ['cancel', 'execute'],
                'service' => PaymentOrderService::class, 'model' => PaymentOrder::class, 'lines_key' => 'lines', 'lines_rel' => 'lines',
                'statuses' => ['draft' => 'Draft', 'open' => 'Open', 'executed' => 'Dieksekusi', 'canceled' => 'Dibatalkan'],
                'fields' => [
                    ['name' => 'rekening_id', 'label' => 'Rekening pembayaran', 'type' => 'select', 'options' => 'bank', 'placeholder' => '— Pilih rekening (wajib saat eksekusi) —'],
                    ['name' => 'memo', 'label' => 'Memo', 'type' => 'text', 'maxlength' => 500],
                ],
                'columns' => [
                    ['key' => 'purchase_invoice_id', 'label' => 'Faktur Pembelian', 'type' => 'select', 'options' => 'purchase_invoices', 'placeholder' => '— Pilih faktur —', 'width' => '28rem'],
                    ['key' => 'nominal', 'label' => 'Nominal dibayar', 'type' => 'number', 'width' => '10rem'],
                ],
                'heading' => 'Tagihan yang dijadwalkan',
                'hint' => 'Nominal tidak boleh melebihi sisa tagihan faktur. Eksekusi membuat Draft Pembayaran Pembelian per pemasok; posting-nya tetap di Pembayaran Pembelian.',
                'show' => [['rekening_id', 'Rekening', 'lookup', 'bank'], ['dieksekusi_pada', 'Dieksekusi pada', 'date'], ['memo', 'Memo', 'text']],
                'line_show' => [['purchase_invoice_id', 'Faktur Pembelian', 'invoice'], ['contact_id', 'Pemasok', 'lookup', 'contacts'], ['nominal', 'Nominal', 'money'], ['purchase_payment_id', 'Draft Pembayaran', 'text']],
                'index' => [['rekening_id', 'Rekening', 'lookup', 'bank']],
            ],
        ];
    }

    public static function get(string $doc): array
    {
        return self::all()[$doc] ?? abort(404);
    }
}
