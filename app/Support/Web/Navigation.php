<?php

namespace App\Support\Web;

use App\Models\User;
use App\Services\Platform\Access\PermissionChecker;

/** Menu samping halaman Web. Tambahkan fitur baru di sini; item disaring menurut hak 'view' pengguna. */
final class Navigation
{
    /** Label menu => [nomor modul rail, jenis: t transaksi, m master, l laporan, k pengaturan]. Mengikuti prototipe terpadu. */
    private const PETA = [
        'Preferensi' => [1, 'k'],
        'Akses Grup' => [1, 'k'],
        'Pengguna' => [1, 'k'],
        'Langganan' => [1, 'k'],
        'Penomoran' => [1, 'k'],
        'Desain Cetakan' => [1, 'k'],
        'Toko Aplikasi' => [1, 'k'],
        'Pajak' => [2, 'm'],
        'Syarat Pembayaran' => [2, 'm'],
        'Pengiriman' => [2, 'm'],
        'FOB' => [2, 'm'],
        'Gaji/Tunjangan' => [2, 'm'],
        'Karyawan' => [2, 'm'],
        'Transaksi Berulang' => [2, 't'],
        'Proses Akhir Bulan' => [2, 't'],
        'Kontak' => [2, 'l'],
        'Transaksi Favorit' => [2, 'l'],
        'Kalender' => [2, 'l'],
        'Log Aktivitas' => [2, 'l'],
        'Akun Perkiraan' => [3, 'm'],
        'Pencatatan Beban' => [3, 't'],
        'Pencatatan Gaji' => [3, 't'],
        'Jurnal Umum' => [3, 't'],
        'Monitor Anggaran' => [3, 'l'],
        'Transfer Anggaran' => [3, 't'],
        'Pengajuan Anggaran' => [3, 't'],
        'RAB Tahunan' => [3, 't'],
        'RAB Bulanan' => [3, 't'],
        'Penutupan Usulan RAB' => [3, 't'],
        'Anggaran' => [3, 'k'],
        'Histori Akun' => [3, 'l'],
        'Log Aktivitas Jurnal' => [3, 'l'],
        'Pembayaran' => [4, 't'],
        'Penerimaan' => [4, 't'],
        'Transfer Bank' => [4, 't'],
        'SmartLink e-Banking' => [4, 'm'],
        'Rekening Koran' => [4, 'l'],
        'Histori Bank' => [4, 'l'],
        'Rekonsiliasi Bank' => [4, 'l'],
        'SmartLink Virtual Account' => [4, 'l'],
        'SmartLink e-Payment' => [4, 'l'],
        'Penawaran Penjualan' => [5, 't'],
        'Pesanan Penjualan' => [5, 't'],
        'Pengiriman Pesanan' => [5, 't'],
        'Uang Muka Penjualan' => [5, 't'],
        'Faktur Penjualan' => [5, 't'],
        'Penerimaan Penjualan' => [5, 't'],
        'Retur Penjualan' => [5, 't'],
        'Kategori Pelanggan' => [5, 'm'],
        'Kategori Penjualan' => [5, 'm'],
        'Pelanggan' => [5, 'm'],
        'Penyesuaian Harga/Diskon' => [5, 'k'],
        'Komisi Penjual' => [5, 'k'],
        'Target Penjualan' => [5, 'k'],
        'SmartLink e-Commerce' => [5, 'k'],
        'Check In' => [5, 'l'],
        'Pesanan Pembelian' => [6, 't'],
        'Penerimaan Barang' => [6, 't'],
        'Uang Muka Pembelian' => [6, 't'],
        'Faktur Pembelian' => [6, 't'],
        'Pembayaran Pembelian' => [6, 't'],
        'Retur Pembelian' => [6, 't'],
        'Harga Pemasok' => [6, 'k'],
        'Kategori Pemasok' => [6, 'm'],
        'Pemasok' => [6, 'm'],
        'Perintah Pembayaran' => [6, 't'],
        'Transfer Pemasok' => [6, 'l'],
        'Permintaan Barang' => [7, 't'],
        'Pemindahan Barang' => [7, 't'],
        'Penyesuaian Persediaan' => [7, 't'],
        'Pekerjaan Pesanan' => [7, 't'],
        'Penambahan Bahan Baku' => [7, 't'],
        'Perintah Stok Opname' => [7, 't'],
        'Hasil Stok Opname' => [7, 't'],
        'Barang & Jasa' => [7, 'm'],
        'Gudang' => [7, 'm'],
        'Satuan Barang' => [7, 'm'],
        'Merek Barang' => [7, 'm'],
        'Pemenuhan Pesanan' => [7, 'l'],
        'Barang per Gudang' => [7, 'l'],
        'Barang Stok Minimum' => [7, 'l'],
        'Aset Tetap' => [8, 'm'],
        'Kategori Aset' => [8, 'm'],
        'Kategori Aset Tetap Pajak' => [8, 'm'],
        'Perubahan Aset Tetap' => [8, 't'],
        'Disposisi Aset Tetap' => [8, 't'],
        'Pindah Aset' => [8, 't'],
        'Aset per Lokasi' => [8, 'l'],
        'e-Faktur CTAS' => [9, 'l'],
        'Email Faktur Pajak' => [9, 'l'],
        'Daftar Laporan' => [10, 'l'],
        'SPT PPN / PPnBM' => [10, 'l'],
        'Analisa AI' => [10, 'l'],
        'Neraca' => [10, 'l'],
        'Laba Rugi' => [10, 'l'],
        'Neraca Saldo' => [10, 'l'],
        'Laporan Buku Besar' => [10, 'l'],
        'Arus Kas' => [10, 'l'],
        'Umur Piutang' => [10, 'l'],
        'Umur Utang' => [10, 'l'],
        'Kartu Stok' => [10, 'l'],
        'Kotak Persetujuan' => [3, 't'],
        'Rekening Kas/Bank' => [4, 'm'],
        'Kode Pajak' => [2, 'm'],
        'Kategori Barang' => [7, 'm'],
        'Lokasi Aset' => [8, 'm'],
        'e-Faktur Coretax' => [9, 'l'],
    ];

    private const MODUL = [
        1 => 'Pengaturan', 2 => 'Perusahaan', 3 => 'Buku Besar', 4 => 'Kas & Bank', 5 => 'Penjualan',
        6 => 'Pembelian', 7 => 'Persediaan', 8 => 'Aset Tetap', 9 => 'Pajak', 10 => 'Laporan',
    ];

    /** Fitur yang belum punya layanan penuh: kartunya diberi label "Segera" kecuali dicantumkan di config('kasira.segera_aktif'). */
    public const SEGERA = ['SmartLink e-Banking', 'Analisa AI'];

    private const JENIS = ['t' => 'Transaksi', 'm' => 'Data master', 'l' => 'Laporan dan monitoring', 'k' => 'Pengaturan'];

    public function __construct(private PermissionChecker $checker)
    {
    }

    /** @return list<array{label:string, route:string, match:string, fitur:?string}> */
    public function items(?User $user): array
    {
        $all = [
            ['label' => 'Beranda', 'route' => 'web.dashboard', 'match' => 'web.dashboard', 'fitur' => null],
            ['label' => 'Kotak Persetujuan', 'route' => 'web.approvals.index', 'match' => 'web.approvals.*', 'fitur' => null],
            ['label' => 'Syarat Pembayaran', 'route' => 'web.accounting.payment-terms.index', 'match' => 'web.accounting.payment-terms.*', 'fitur' => 'syarat_pembayaran'],
            ['label' => 'Akun Perkiraan', 'route' => 'web.ledger.accounts.index', 'match' => 'web.ledger.accounts.*', 'fitur' => 'akun_perkiraan'],
            ['label' => 'Rekening Kas/Bank', 'route' => 'web.cashbank.accounts.index', 'match' => 'web.cashbank.accounts.*', 'fitur' => 'akun_perkiraan'],
            ['label' => 'Kode Pajak', 'route' => 'web.tax.codes.index', 'match' => 'web.tax.codes.*', 'fitur' => 'pajak'],
            ['label' => 'Kontak', 'route' => 'web.hr.contacts.index', 'match' => 'web.hr.contacts.*', 'fitur' => 'kontak'],
            ['label' => 'Karyawan', 'route' => 'web.hr.employees.index', 'match' => 'web.hr.employees.*', 'fitur' => 'karyawan'],
            ['label' => 'Gaji/Tunjangan', 'route' => 'web.hr.salary-components.index', 'match' => 'web.hr.salary-components.*', 'fitur' => 'gaji_tunjangan'],
            ['label' => 'Pencatatan Gaji', 'route' => 'web.hr.payroll.index', 'match' => 'web.hr.payroll.*', 'fitur' => 'pencatatan_gaji'],
            ['label' => 'Pelanggan', 'route' => 'web.sales.customers.index', 'match' => 'web.sales.customers.*', 'fitur' => 'pelanggan'],
            ['label' => 'Pemasok', 'route' => 'web.purchasing.suppliers.index', 'match' => 'web.purchasing.suppliers.*', 'fitur' => 'pemasok'],
            ['label' => 'Barang & Jasa', 'route' => 'web.stock.items.index', 'match' => 'web.stock.items.*', 'fitur' => 'barang_jasa'],
            ['label' => 'Kategori Barang', 'route' => 'web.stock.item-categories.index', 'match' => 'web.stock.item-categories.*', 'fitur' => 'barang_jasa'],
            ['label' => 'Satuan Barang', 'route' => 'web.stock.units.index', 'match' => 'web.stock.units.*', 'fitur' => 'satuan_barang'],
            ['label' => 'Merek Barang', 'route' => 'web.stock.brands.index', 'match' => 'web.stock.brands.*', 'fitur' => 'merek_barang'],
            ['label' => 'Gudang', 'route' => 'web.stock.warehouses.index', 'match' => 'web.stock.warehouses.*', 'fitur' => 'gudang'],
            ['label' => 'Transaksi Berulang', 'route' => 'web.hr.recurring.index', 'match' => 'web.hr.recurring.*', 'fitur' => 'transaksi_berulang'],
            ['label' => 'Komisi Penjual', 'route' => 'web.sales.commission-rules.index', 'match' => 'web.sales.commission-rules.*', 'fitur' => 'komisi_penjual'],
            ['label' => 'Target Penjualan', 'route' => 'web.sales.sales-targets.index', 'match' => 'web.sales.sales-targets.*', 'fitur' => 'target_penjualan'],
            ['label' => 'Aset Tetap', 'route' => 'web.fixed-assets.assets.index', 'match' => 'web.fixed-assets.assets.*', 'fitur' => 'aset_tetap'],
            ['label' => 'Kategori Aset', 'route' => 'web.fixed-assets.categories.index', 'match' => 'web.fixed-assets.categories.*', 'fitur' => 'kategori_aset'],
            ['label' => 'Lokasi Aset', 'route' => 'web.fixed-assets.locations.index', 'match' => 'web.fixed-assets.locations.*', 'fitur' => 'pindah_aset'],
            ['label' => 'Pindah Aset', 'route' => 'web.fixed-assets.transfers.index', 'match' => 'web.fixed-assets.transfers.*', 'fitur' => 'pindah_aset'],
            ['label' => 'Perubahan Aset Tetap', 'route' => 'web.fa-docs.asset_change.index', 'match' => 'web.fa-docs.asset_change.*', 'fitur' => 'perubahan_aset_tetap'],
            ['label' => 'Disposisi Aset Tetap', 'route' => 'web.fa-docs.asset_disposal.index', 'match' => 'web.fa-docs.asset_disposal.*', 'fitur' => 'disposisi_aset_tetap'],
            ['label' => 'Proses Akhir Bulan', 'route' => 'web.close.index', 'match' => 'web.close.*', 'fitur' => 'proses_akhir_bulan'],
            ['label' => 'Penomoran', 'route' => 'web.accounting.numbering.index', 'match' => 'web.accounting.numbering.*', 'fitur' => 'penomoran'],
            ['label' => 'Preferensi', 'route' => 'web.settings.preferences.edit', 'match' => 'web.settings.preferences.*', 'fitur' => 'preferensi'],
            ['label' => 'Desain Cetakan', 'route' => 'web.settings.print-templates.index', 'match' => 'web.settings.print-templates.*', 'fitur' => 'desain_cetakan'],
            ['label' => 'Akses Grup', 'route' => 'web.settings.access-groups.index', 'match' => 'web.settings.access-groups.*', 'fitur' => 'akses_grup'],
            ['label' => 'Pengguna', 'route' => 'web.settings.users.index', 'match' => 'web.settings.users.*', 'fitur' => 'pengguna'],
            ['label' => 'Divisi', 'route' => 'web.settings.divisions.index', 'match' => 'web.settings.divisions.*', 'fitur' => 'pengguna'],
            ['label' => 'Langganan', 'route' => 'web.subscription.index', 'match' => 'web.subscription.*', 'fitur' => null], // SA-13: semua anggota boleh melihat; bayar = Owner
            ['label' => 'Pengiriman', 'route' => 'web.masters.shipping-methods.index', 'match' => 'web.masters.shipping-methods.*', 'fitur' => 'pengiriman'],
            ['label' => 'FOB', 'route' => 'web.masters.fob-terms.index', 'match' => 'web.masters.fob-terms.*', 'fitur' => 'fob'],
            ['label' => 'Kategori Pelanggan', 'route' => 'web.masters.customer-categories.index', 'match' => 'web.masters.customer-categories.*', 'fitur' => 'kategori_pelanggan'],
            ['label' => 'Kategori Penjualan', 'route' => 'web.masters.sales-categories.index', 'match' => 'web.masters.sales-categories.*', 'fitur' => 'kategori_penjualan'],
            ['label' => 'Kategori Pemasok', 'route' => 'web.masters.supplier-categories.index', 'match' => 'web.masters.supplier-categories.*', 'fitur' => 'kategori_pemasok'],
            ['label' => 'Penerimaan', 'route' => 'web.docs.cash_receipt.index', 'match' => 'web.docs.cash_receipt.*', 'fitur' => 'penerimaan'],
            ['label' => 'Pembayaran', 'route' => 'web.docs.cash_payment.index', 'match' => 'web.docs.cash_payment.*', 'fitur' => 'pembayaran'],
            ['label' => 'Transfer Bank', 'route' => 'web.docs.bank_transfer.index', 'match' => 'web.docs.bank_transfer.*', 'fitur' => 'transfer_bank'],
            ['label' => 'SmartLink e-Banking', 'route' => 'web.cashbank.ebanking', 'match' => 'web.cashbank.ebanking', 'fitur' => 'smartlink_e_banking'],
            ['label' => 'Transfer Pemasok', 'route' => 'web.docs.supplier_transfer.index', 'match' => 'web.docs.supplier_transfer.*', 'fitur' => 'transfer_pemasok'],
            ['label' => 'Rekening Koran', 'route' => 'web.cashbank.statements.index', 'match' => 'web.cashbank.statements.*', 'fitur' => 'rekening_koran'],
            ['label' => 'Rekonsiliasi Bank', 'route' => 'web.cashbank.recon.index', 'match' => 'web.cashbank.recon.*', 'fitur' => 'rekonsiliasi_bank'],
            ['label' => 'SmartLink e-Payment', 'route' => 'web.cashbank.epayment.index', 'match' => 'web.cashbank.epayment.*', 'fitur' => 'penerimaan_penjualan'],
            ['label' => 'Pencatatan Beban', 'route' => 'web.docs.expense.index', 'match' => 'web.docs.expense.*', 'fitur' => 'pencatatan_beban'],
            ['label' => 'Jurnal Umum', 'route' => 'web.ledger.journals.index', 'match' => 'web.ledger.journals.*', 'fitur' => 'jurnal_umum'],
            ['label' => 'Penawaran Penjualan', 'route' => 'web.trade.sales_quotation.index', 'match' => 'web.trade.sales_quotation.*', 'fitur' => 'penawaran_penjualan'],
            ['label' => 'Pesanan Penjualan', 'route' => 'web.trade.sales_order.index', 'match' => 'web.trade.sales_order.*', 'fitur' => 'pesanan_penjualan'],
            ['label' => 'Pengiriman Pesanan', 'route' => 'web.trade.sales_delivery.index', 'match' => 'web.trade.sales_delivery.*', 'fitur' => 'pengiriman_pesanan'],
            ['label' => 'Faktur Penjualan', 'route' => 'web.trade.sales_invoice.index', 'match' => 'web.trade.sales_invoice.*', 'fitur' => 'faktur_penjualan'],
            ['label' => 'Retur Penjualan', 'route' => 'web.trade.sales_return.index', 'match' => 'web.trade.sales_return.*', 'fitur' => 'retur_penjualan'],
            ['label' => 'Pesanan Pembelian', 'route' => 'web.trade.purchase_order.index', 'match' => 'web.trade.purchase_order.*', 'fitur' => 'pesanan_pembelian'],
            ['label' => 'Penerimaan Barang', 'route' => 'web.trade.goods_receipt.index', 'match' => 'web.trade.goods_receipt.*', 'fitur' => 'penerimaan_barang'],
            ['label' => 'Faktur Pembelian', 'route' => 'web.trade.purchase_invoice.index', 'match' => 'web.trade.purchase_invoice.*', 'fitur' => 'faktur_pembelian'],
            ['label' => 'Retur Pembelian', 'route' => 'web.trade.purchase_return.index', 'match' => 'web.trade.purchase_return.*', 'fitur' => 'retur_pembelian'],
            ['label' => 'Permintaan Barang', 'route' => 'web.stockdoc.item_request.index', 'match' => 'web.stockdoc.item_request.*', 'fitur' => 'permintaan_barang'],
            ['label' => 'Pemindahan Barang', 'route' => 'web.stockdoc.stock_transfer.index', 'match' => 'web.stockdoc.stock_transfer.*', 'fitur' => 'pemindahan_barang'],
            ['label' => 'Penyesuaian Persediaan', 'route' => 'web.stockdoc.stock_adjustment.index', 'match' => 'web.stockdoc.stock_adjustment.*', 'fitur' => 'penyesuaian_persediaan'],
            ['label' => 'Perintah Stok Opname', 'route' => 'web.stockdoc.stock_opname_order.index', 'match' => 'web.stockdoc.stock_opname_order.*', 'fitur' => 'perintah_stok_opname'],
            ['label' => 'Hasil Stok Opname', 'route' => 'web.stockdoc.stock_opname_result.index', 'match' => 'web.stockdoc.stock_opname_result.*', 'fitur' => 'hasil_stok_opname'],
            ['label' => 'Pekerjaan Pesanan', 'route' => 'web.stockdoc.work_order.index', 'match' => 'web.stockdoc.work_order.*', 'fitur' => 'pekerjaan_pesanan'],
            ['label' => 'Penambahan Bahan Baku', 'route' => 'web.stockdoc.work_order_addition.index', 'match' => 'web.stockdoc.work_order_addition.*', 'fitur' => 'penambahan_bahan_baku'],
            ['label' => 'Perintah Pembayaran', 'route' => 'web.stockdoc.payment_order.index', 'match' => 'web.stockdoc.payment_order.*', 'fitur' => 'perintah_pembayaran'],
            ['label' => 'Penerimaan Penjualan', 'route' => 'web.alloc.sales_receipt.index', 'match' => 'web.alloc.sales_receipt.*', 'fitur' => 'penerimaan_penjualan'],
            ['label' => 'Uang Muka Penjualan', 'route' => 'web.alloc.sales_down_payment.index', 'match' => 'web.alloc.sales_down_payment.*', 'fitur' => 'uang_muka_penjualan'],
            ['label' => 'Pembayaran Pembelian', 'route' => 'web.alloc.purchase_payment.index', 'match' => 'web.alloc.purchase_payment.*', 'fitur' => 'pembayaran_pembelian'],
            ['label' => 'Uang Muka Pembelian', 'route' => 'web.alloc.purchase_down_payment.index', 'match' => 'web.alloc.purchase_down_payment.*', 'fitur' => 'uang_muka_pembelian'],
            ['label' => 'Harga Pemasok', 'route' => 'web.purchasing.supplier-prices.index', 'match' => 'web.purchasing.supplier-prices.*', 'fitur' => 'harga_pemasok'],
            ['label' => 'Penyesuaian Harga/Diskon', 'route' => 'web.sales.price-adjustments.index', 'match' => 'web.sales.price-adjustments.*', 'fitur' => 'penyesuaian_harga_diskon'],
            ['label' => 'Barang Stok Minimum', 'route' => 'web.stock.min-stock.index', 'match' => 'web.stock.min-stock.*', 'fitur' => 'barang_stok_minimum'],
            ['label' => 'Pemenuhan Pesanan', 'route' => 'web.stock.fulfillment.index', 'match' => 'web.stock.fulfillment.*', 'fitur' => 'pemenuhan_pesanan'],
            ['label' => 'Anggaran', 'route' => 'web.ledger.budgets.index', 'match' => 'web.ledger.budgets.*', 'fitur' => 'anggaran'],
            ['label' => 'Monitor Anggaran', 'route' => 'web.ledger.budget-monitor', 'match' => 'web.ledger.budget-monitor', 'fitur' => 'monitor_anggaran'],
            ['label' => 'Transfer Anggaran', 'route' => 'web.ledger.budget-transfers.index', 'match' => 'web.ledger.budget-transfers.*', 'fitur' => 'transfer_anggaran'],
            ['label' => 'Pengajuan Anggaran', 'route' => 'web.ledger.budget-requests.index', 'match' => 'web.ledger.budget-requests.*', 'fitur' => 'pengajuan_anggaran'],
            ['label' => 'RAB Tahunan', 'route' => 'web.ledger.budget-plans.index', 'match' => 'web.ledger.budget-plans.*', 'fitur' => 'pengajuan_anggaran'],
            ['label' => 'RAB Bulanan', 'route' => 'web.ledger.budget-monthly.index', 'match' => 'web.ledger.budget-monthly.*', 'fitur' => 'pengajuan_anggaran'],
            ['label' => 'Penutupan Usulan RAB', 'route' => 'web.ledger.budget-deadlines.index', 'match' => 'web.ledger.budget-deadlines.*', 'fitur' => 'pengajuan_anggaran'],
            ['label' => 'Transaksi Favorit', 'route' => 'web.company.favorites.index', 'match' => 'web.company.favorites.*', 'fitur' => 'transaksi_favorit'],
            ['label' => 'Kalender', 'route' => 'web.company.calendar.index', 'match' => 'web.company.calendar.*', 'fitur' => 'kalender'],
            ['label' => 'Log Aktivitas', 'route' => 'web.reports.activity-log', 'match' => 'web.reports.activity-log', 'fitur' => 'log_aktivitas'],
            ['label' => 'Kategori Aset Tetap Pajak', 'route' => 'web.tax.asset-categories.index', 'match' => 'web.tax.asset-categories.*', 'fitur' => 'kategori_aset_tetap_pajak'],
            ['label' => 'Email Faktur Pajak', 'route' => 'web.tax.invoice-emails.index', 'match' => 'web.tax.invoice-emails.*', 'fitur' => 'email_faktur_pajak'],
            ['label' => 'SmartLink Virtual Account', 'route' => 'web.cashbank.va.index', 'match' => 'web.cashbank.va.*', 'fitur' => 'smartlink_virtual_account'],
            ['label' => 'Check In', 'route' => 'web.sales.check-ins.index', 'match' => 'web.sales.check-ins.*', 'fitur' => 'check_in'],
            ['label' => 'SmartLink e-Commerce', 'route' => 'web.sales.ecommerce.index', 'match' => 'web.sales.ecommerce.*', 'fitur' => 'smartlink_e_commerce'],
            ['label' => 'e-Faktur Coretax', 'route' => 'web.tax.ctas.index', 'match' => 'web.tax.ctas.*', 'fitur' => 'e_faktur_ctas'],
            ['label' => 'Analisa AI', 'route' => 'web.reports.ai.index', 'match' => 'web.reports.ai.*', 'fitur' => 'analisa_ai'],
            ['label' => 'Toko Aplikasi', 'route' => 'web.settings.app-store', 'match' => 'web.settings.app-store', 'fitur' => 'accurate_store'],
            ['label' => 'Daftar Laporan', 'route' => 'web.reports.index', 'match' => 'web.reports.index', 'fitur' => 'daftar_laporan'],
            ['label' => 'Histori Akun', 'route' => 'web.reports.account-history', 'match' => 'web.reports.account-history', 'fitur' => 'histori_akun'],
            ['label' => 'Histori Bank', 'route' => 'web.reports.bank-history', 'match' => 'web.reports.bank-history', 'fitur' => 'histori_bank'],
            ['label' => 'Barang per Gudang', 'route' => 'web.reports.stock-per-warehouse', 'match' => 'web.reports.stock-per-warehouse', 'fitur' => 'barang_per_gudang'],
            ['label' => 'Aset per Lokasi', 'route' => 'web.reports.assets-per-location', 'match' => 'web.reports.assets-per-location', 'fitur' => 'aset_per_lokasi'],
            ['label' => 'SPT PPN / PPnBM', 'route' => 'web.reports.vat-return', 'match' => 'web.reports.vat-return', 'fitur' => 'spt_ppn_ppnbm'],
            ['label' => 'Log Aktivitas Jurnal', 'route' => 'web.reports.journal-log', 'match' => 'web.reports.journal-log', 'fitur' => 'log_aktivitas_jurnal'],
            ['label' => 'Neraca', 'route' => 'web.reports.balance-sheet', 'match' => 'web.reports.balance-sheet', 'fitur' => 'laporan_keuangan'],
            ['label' => 'Laba Rugi', 'route' => 'web.reports.income-statement', 'match' => 'web.reports.income-statement', 'fitur' => 'laporan_keuangan'],
            ['label' => 'Neraca Saldo', 'route' => 'web.reports.trial-balance', 'match' => 'web.reports.trial-balance', 'fitur' => 'laporan_keuangan'],
            ['label' => 'Laporan Buku Besar', 'route' => 'web.reports.general-ledger', 'match' => 'web.reports.general-ledger', 'fitur' => 'laporan_keuangan'],
            ['label' => 'Arus Kas', 'route' => 'web.reports.cash-flow', 'match' => 'web.reports.cash-flow', 'fitur' => 'laporan_keuangan'],
            ['label' => 'Umur Piutang', 'route' => 'web.reports.ar-aging', 'match' => 'web.reports.ar-aging', 'fitur' => 'umur_piutang'],
            ['label' => 'Umur Utang', 'route' => 'web.reports.ap-aging', 'match' => 'web.reports.ap-aging', 'fitur' => 'umur_utang'],
            ['label' => 'Kartu Stok', 'route' => 'web.reports.stock-card', 'match' => 'web.reports.stock-card', 'fitur' => 'barang_per_gudang'],


        ];


        return array_values(array_filter($all, fn (array $i) => $i['fitur'] === null
            || ($user !== null && $this->checker->can($user, $i['fitur'], 'view'))));
    }

    /**
     * Menu untuk rail ikon + panel fitur (seperti prototipe). Hanya modul yang punya fitur yang tampil.
     *
     * @return list<array{no:int, nama:string, grup:list<array{jenis:string, judul:string, item:list<array{label:string, route:string, match:string}>}>}>
     */
    public function modules(?User $user): array
    {
        $per = [];
        $tanpaFitur = [];
        foreach ($this->items($user) as $i) {
            if ($i['route'] === 'web.dashboard') {
                continue; // Beranda sudah punya tombol sendiri di rail; jangan jadi kartu di panel Pengaturan
            }
            [$no, $jenis] = self::PETA[$i['label']] ?? [1, 'm'];
            $kartu = ['label' => $i['label'], 'route' => $i['route'], 'match' => $i['match']];
            if ($i['fitur'] === null) {
                $tanpaFitur[] = [$no, $jenis, $kartu]; // terbuka untuk semua role: jangan memunculkan modul yang tidak punya fitur lain
                continue;
            }
            $per[$no][$jenis][] = $kartu;
        }
        foreach ($tanpaFitur as [$no, $jenis, $kartu]) {
            if (! empty($per[$no])) {
                $per[$no][$jenis][] = $kartu;
            }
        }

        $out = [];
        foreach (self::MODUL as $no => $nama) {
            if (empty($per[$no])) {
                continue;
            }
            $grup = [];
            foreach (self::JENIS as $kode => $judul) {
                if (! empty($per[$no][$kode])) {
                    $grup[] = ['jenis' => $kode, 'judul' => $judul, 'item' => $per[$no][$kode]];
                }
            }
            $out[] = ['no' => $no, 'nama' => $nama, 'grup' => $grup];
        }

        return $out;
    }
}
