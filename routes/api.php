<?php

/*
| Digabung otomatis dari routes/api/index.php
| (beserta semua berkas yang di-require-nya) oleh tools/gabung_route.php.
| Penanda "MULAI/SELESAI" menunjukkan asal tiap potongan. Urutan = urutan require lama (penting untuk pencocokan rute).
*/

use App\Http\Controllers\Api\Accounting\AccountController;
use App\Http\Controllers\Api\Accounting\AgingReportController;
use App\Http\Controllers\Api\Accounting\ApprovalController;
use App\Http\Controllers\Api\Accounting\ApprovalRuleController;
use App\Http\Controllers\Api\Accounting\CashFlowController;
use App\Http\Controllers\Api\Accounting\DashboardController;
use App\Http\Controllers\Api\Accounting\DocumentPostingController;
use App\Http\Controllers\Api\Accounting\FinancialReportController;
use App\Http\Controllers\Api\Accounting\JournalController;
use App\Http\Controllers\Api\Accounting\LedgerReportController;
use App\Http\Controllers\Api\Accounting\NumberingController;
use App\Http\Controllers\Api\Accounting\OpeningBalanceController;
use App\Http\Controllers\Api\Accounting\PaymentTermController;
use App\Http\Controllers\Api\Accounting\PeriodCloseController;
use App\Http\Controllers\Api\Accounting\PeriodController;
use App\Http\Controllers\Api\Accounting\SalesPurchaseReportController;
use App\Http\Controllers\Api\Accounting\SystemAccountController;
use App\Http\Controllers\Api\Accounting\TaxCodeController;
use App\Http\Controllers\Api\Accounting\VatReturnController;
use App\Http\Controllers\Api\CashBank\BankAccountController;
use App\Http\Controllers\Api\CashBank\BankHistoryController;
use App\Http\Controllers\Api\CashBank\BankReconciliationController;
use App\Http\Controllers\Api\CashBank\BankStatementController;
use App\Http\Controllers\Api\CashBank\CashDocumentController;
use App\Http\Controllers\Api\FixedAssets\AssetCategoryController;
use App\Http\Controllers\Api\FixedAssets\AssetChangeController;
use App\Http\Controllers\Api\FixedAssets\AssetDisposalController;
use App\Http\Controllers\Api\FixedAssets\AssetLocationController;
use App\Http\Controllers\Api\FixedAssets\DepreciationController;
use App\Http\Controllers\Api\FixedAssets\FixedAssetController;
use App\Http\Controllers\Api\Hr\ContactController;
use App\Http\Controllers\Api\Hr\EmployeeController;
use App\Http\Controllers\Api\Hr\PayrollRunController;
use App\Http\Controllers\Api\Hr\RecurringController;
use App\Http\Controllers\Api\Hr\SalaryComponentController;
use App\Http\Controllers\Api\Integration\IntegrationController;
use App\Http\Controllers\Api\Integration\MidtransWebhookController;
use App\Http\Controllers\Api\Integration\PlatformMidtransWebhookController;
use App\Http\Controllers\Api\Integration\StoreOrderController;
use App\Http\Controllers\Api\Platform\AccessGroupController;
use App\Http\Controllers\Api\Platform\ActivityLogController;
use App\Http\Controllers\Api\Platform\AuthController;
use App\Http\Controllers\Api\Platform\CompanyController;
use App\Http\Controllers\Api\Platform\CompanyUserController;
use App\Http\Controllers\Api\Platform\SettingsController;
use App\Http\Controllers\Api\Purchasing\GoodsReceiptController;
use App\Http\Controllers\Api\Purchasing\PaymentOrderController;
use App\Http\Controllers\Api\Purchasing\PurchaseDownPaymentController;
use App\Http\Controllers\Api\Purchasing\PurchaseInvoiceController;
use App\Http\Controllers\Api\Purchasing\PurchaseOrderController;
use App\Http\Controllers\Api\Purchasing\PurchasePaymentController;
use App\Http\Controllers\Api\Purchasing\PurchaseReturnController;
use App\Http\Controllers\Api\Purchasing\SupplierController;
use App\Http\Controllers\Api\Sales\B9MasterController as M;
use App\Http\Controllers\Api\Sales\CheckInController;
use App\Http\Controllers\Api\Sales\CommissionController;
use App\Http\Controllers\Api\Sales\CustomerController;
use App\Http\Controllers\Api\Sales\SalesDeliveryController;
use App\Http\Controllers\Api\Sales\SalesDownPaymentController;
use App\Http\Controllers\Api\Sales\SalesInvoiceBillableController;
use App\Http\Controllers\Api\Sales\SalesInvoiceController;
use App\Http\Controllers\Api\Sales\SalesOrderController;
use App\Http\Controllers\Api\Sales\SalesQuotationController;
use App\Http\Controllers\Api\Sales\SalesReceiptController;
use App\Http\Controllers\Api\Sales\SalesReturnController;
use App\Http\Controllers\Api\Stock\ItemRequestController;
use App\Http\Controllers\Api\Stock\OpeningStockController;
use App\Http\Controllers\Api\Stock\OpnameOrderController;
use App\Http\Controllers\Api\Stock\OpnameResultController;
use App\Http\Controllers\Api\Stock\StockAdjustmentController;
use App\Http\Controllers\Api\Stock\StockMasterController;
use App\Http\Controllers\Api\Stock\StockReportController;
use App\Http\Controllers\Api\Stock\StockTransferController;
use App\Http\Controllers\Api\Stock\WorkOrderAdditionController;
use App\Http\Controllers\Api\Stock\WorkOrderCompletionController;
use App\Http\Controllers\Api\Stock\WorkOrderController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

/*
|--------------------------------------------------------------------------
| Rute per modul (routes/api/*.php)
|--------------------------------------------------------------------------
| Urutan = urutan registrasi lama (urutan provider di config/app.php); urutan penting untuk pencocokan rute.
| Awalan 'api' dan middleware 'api' berasal dari RouteServiceProvider; berkas modul memakai prefix 'v1'.
*/
// ▼ MULAI routes/api/sales_delivery_downpayment.php
Route::prefix('v1')->middleware(['auth:sanctum', 'company'])->group(function () {
    // UC-29 Penawaran (tanpa jurnal): draft -> open/cancel/close; to-order menyalin ke Pesanan draft
    $docs = [
        ['sales-quotations', SalesQuotationController::class, 'penawaran_penjualan'],
        ['sales-orders', SalesOrderController::class, 'pesanan_penjualan'], // UC-30
    ];
    foreach ($docs as [$path, $ctl, $feat]) {
        Route::get($path, [$ctl, 'index'])->middleware("feature:{$feat},view");
        Route::post($path, [$ctl, 'store'])->middleware("feature:{$feat},create");
        Route::get("{$path}/{id}", [$ctl, 'show'])->whereNumber('id')->middleware("feature:{$feat},view");
        Route::put("{$path}/{id}", [$ctl, 'update'])->whereNumber('id')->middleware("feature:{$feat},update");
        Route::delete("{$path}/{id}", [$ctl, 'destroy'])->whereNumber('id')->middleware("feature:{$feat},delete");
        Route::post("{$path}/{id}/open", [$ctl, 'open'])->whereNumber('id')->middleware("feature:{$feat},update");
        Route::post("{$path}/{id}/cancel", [$ctl, 'cancel'])->whereNumber('id')->middleware("feature:{$feat},update");
        Route::post("{$path}/{id}/close", [$ctl, 'close'])->whereNumber('id')->middleware("feature:{$feat},update");
    }
    Route::post('sales-quotations/{id}/to-order', [SalesQuotationController::class, 'toOrder'])->whereNumber('id')->middleware('feature:pesanan_penjualan,create');

    // UC-31 Pengiriman Pesanan (draft). Posting/Void: documents/sales_delivery/{id}/post|void
    Route::get('sales-deliveries', [SalesDeliveryController::class, 'index'])->middleware('feature:pengiriman_pesanan,view');
    Route::post('sales-deliveries', [SalesDeliveryController::class, 'store'])->middleware('feature:pengiriman_pesanan,create');
    Route::get('sales-deliveries/deliverable/{soId}', [SalesDeliveryController::class, 'deliverable'])->whereNumber('soId')->middleware('feature:pengiriman_pesanan,view');
    Route::get('sales-deliveries/{id}', [SalesDeliveryController::class, 'show'])->whereNumber('id')->middleware('feature:pengiriman_pesanan,view');
    Route::put('sales-deliveries/{id}', [SalesDeliveryController::class, 'update'])->whereNumber('id')->middleware('feature:pengiriman_pesanan,update');
    Route::delete('sales-deliveries/{id}', [SalesDeliveryController::class, 'destroy'])->whereNumber('id')->middleware('feature:pengiriman_pesanan,delete');

    // UC-32 Uang Muka Penjualan (draft). Posting/Void: documents/sales_down_payment/{id}/post|void
    Route::get('sales-down-payments', [SalesDownPaymentController::class, 'index'])->middleware('feature:uang_muka_penjualan,view');
    Route::post('sales-down-payments', [SalesDownPaymentController::class, 'store'])->middleware('feature:uang_muka_penjualan,create');
    Route::get('sales-down-payments/{id}', [SalesDownPaymentController::class, 'show'])->whereNumber('id')->middleware('feature:uang_muka_penjualan,view');
    Route::put('sales-down-payments/{id}', [SalesDownPaymentController::class, 'update'])->whereNumber('id')->middleware('feature:uang_muka_penjualan,update');
    Route::delete('sales-down-payments/{id}', [SalesDownPaymentController::class, 'destroy'])->whereNumber('id')->middleware('feature:uang_muka_penjualan,delete');
});
// ▲ SELESAI routes/api/sales_delivery_downpayment.php
// ▼ MULAI routes/api/sales_billable.php
Route::prefix('v1')->middleware(['auth:sanctum', 'company'])->group(function () {
    Route::get('sales-invoices/billable/{deliveryId}', [SalesInvoiceBillableController::class, 'show'])->whereNumber('deliveryId')->middleware('feature:faktur_penjualan,view');
});
// ▲ SELESAI routes/api/sales_billable.php
// ▼ MULAI routes/api/sales_commission_targets.php
Route::prefix('v1')->middleware(['auth:sanctum', 'company'])->group(function () {
    $masters = ['commission-rules' => 'komisi_penjual', 'sales-targets' => 'target_penjualan', 'print-templates' => 'desain_cetakan'];
    // desain bawaan per jenis dokumen (didaftarkan sebelum {id})
    Route::get('print-templates/default/{docType}', [M::class, 'defaultTemplate'])->middleware('feature:desain_cetakan,view');
    foreach ($masters as $uri => $fitur) {
        Route::get($uri, [M::class, 'index'])->defaults('res', $uri)->middleware("feature:{$fitur},view");
        Route::post($uri, [M::class, 'store'])->defaults('res', $uri)->middleware("feature:{$fitur},create");
        Route::get("{$uri}/{id}", [M::class, 'show'])->defaults('res', $uri)->whereNumber('id')->middleware("feature:{$fitur},view");
        Route::put("{$uri}/{id}", [M::class, 'update'])->defaults('res', $uri)->whereNumber('id')->middleware("feature:{$fitur},update");
        Route::delete("{$uri}/{id}", [M::class, 'destroy'])->defaults('res', $uri)->whereNumber('id')->middleware("feature:{$fitur},delete");
    }

    // Komisi dan Target
    Route::post('commissions/calculate', [CommissionController::class, 'calculate'])->middleware('feature:komisi_penjual,create');
    Route::get('commissions', [CommissionController::class, 'index'])->middleware('feature:komisi_penjual,view');
    Route::put('sales-invoices/{id}/salesperson', [CommissionController::class, 'setSalesperson'])->whereNumber('id')->middleware('feature:komisi_penjual,update');
    Route::get('sales-targets/{id}/achievement', [CommissionController::class, 'achievement'])->whereNumber('id')->middleware('feature:target_penjualan,view');

    // SPT PPN / PPnBM (rekap dari jurnal)
    Route::get('reports/spt-ppn', VatReturnController::class)->middleware('feature:spt_ppn_ppnbm,view');
});
// ▲ SELESAI routes/api/sales_commission_targets.php
// ▼ MULAI routes/api/purchasing_receipts.php
Route::prefix('v1')->middleware(['auth:sanctum', 'company'])->group(function () {
    // UC-39 Pesanan Pembelian (tanpa jurnal): Draft -> open/cancel/close
    Route::get('purchase-orders', [PurchaseOrderController::class, 'index'])->middleware('feature:pesanan_pembelian,view');
    Route::post('purchase-orders', [PurchaseOrderController::class, 'store'])->middleware('feature:pesanan_pembelian,create');
    Route::get('purchase-orders/{id}', [PurchaseOrderController::class, 'show'])->whereNumber('id')->middleware('feature:pesanan_pembelian,view');
    Route::put('purchase-orders/{id}', [PurchaseOrderController::class, 'update'])->whereNumber('id')->middleware('feature:pesanan_pembelian,update');
    Route::delete('purchase-orders/{id}', [PurchaseOrderController::class, 'destroy'])->whereNumber('id')->middleware('feature:pesanan_pembelian,delete');
    Route::post('purchase-orders/{id}/open', [PurchaseOrderController::class, 'open'])->whereNumber('id')->middleware('feature:pesanan_pembelian,update');
    Route::post('purchase-orders/{id}/cancel', [PurchaseOrderController::class, 'cancel'])->whereNumber('id')->middleware('feature:pesanan_pembelian,update');
    Route::post('purchase-orders/{id}/close', [PurchaseOrderController::class, 'close'])->whereNumber('id')->middleware('feature:pesanan_pembelian,update');

    // UC-40 Penerimaan Barang (draft). Posting/Void: documents/goods_receipt/{id}/post|void
    Route::get('goods-receipts', [GoodsReceiptController::class, 'index'])->middleware('feature:penerimaan_barang,view');
    Route::post('goods-receipts', [GoodsReceiptController::class, 'store'])->middleware('feature:penerimaan_barang,create');
    Route::get('goods-receipts/{id}', [GoodsReceiptController::class, 'show'])->whereNumber('id')->middleware('feature:penerimaan_barang,view');
    Route::put('goods-receipts/{id}', [GoodsReceiptController::class, 'update'])->whereNumber('id')->middleware('feature:penerimaan_barang,update');
    Route::delete('goods-receipts/{id}', [GoodsReceiptController::class, 'destroy'])->whereNumber('id')->middleware('feature:penerimaan_barang,delete');
    Route::get('goods-receipts/receivable/{poId}', [GoodsReceiptController::class, 'receivable'])->whereNumber('poId')->middleware('feature:penerimaan_barang,view');

    // UC-41 Uang Muka Pembelian (draft). Posting/Void: documents/purchase_down_payment/{id}/post|void
    Route::get('purchase-down-payments', [PurchaseDownPaymentController::class, 'index'])->middleware('feature:uang_muka_pembelian,view');
    Route::post('purchase-down-payments', [PurchaseDownPaymentController::class, 'store'])->middleware('feature:uang_muka_pembelian,create');
    Route::get('purchase-down-payments/{id}', [PurchaseDownPaymentController::class, 'show'])->whereNumber('id')->middleware('feature:uang_muka_pembelian,view');
    Route::put('purchase-down-payments/{id}', [PurchaseDownPaymentController::class, 'update'])->whereNumber('id')->middleware('feature:uang_muka_pembelian,update');
    Route::delete('purchase-down-payments/{id}', [PurchaseDownPaymentController::class, 'destroy'])->whereNumber('id')->middleware('feature:uang_muka_pembelian,delete');
});
// ▲ SELESAI routes/api/purchasing_receipts.php
// ▼ MULAI routes/api/stock_requests_orders.php
Route::prefix('v1')->middleware(['auth:sanctum', 'company'])->group(function () {
    // CRUD Draft. Dokumen akuntansi (work_order, work_order_addition, work_order_completion): Posting/Void lewat /documents/{type}/{id}/post|void.
    $crud = [
        'item-requests' => [ItemRequestController::class, 'permintaan_barang'],
        'payment-orders' => [PaymentOrderController::class, 'perintah_pembayaran'],
        'work-orders' => [WorkOrderController::class, 'pekerjaan_pesanan'],
        'work-order-additions' => [WorkOrderAdditionController::class, 'penambahan_bahan_baku'],
        'work-order-completions' => [WorkOrderCompletionController::class, 'pekerjaan_pesanan'],
    ];
    foreach ($crud as $uri => [$ctl, $fitur]) {
        Route::get($uri, [$ctl, 'index'])->middleware("feature:{$fitur},view");
        Route::post($uri, [$ctl, 'store'])->middleware("feature:{$fitur},create");
        Route::get("{$uri}/{id}", [$ctl, 'show'])->whereNumber('id')->middleware("feature:{$fitur},view");
        Route::put("{$uri}/{id}", [$ctl, 'update'])->whereNumber('id')->middleware("feature:{$fitur},update");
        Route::delete("{$uri}/{id}", [$ctl, 'destroy'])->whereNumber('id')->middleware("feature:{$fitur},delete");
    }

    // Permintaan Barang: Draft -> Open -> Closed/Canceled
    Route::post('item-requests/{id}/open', [ItemRequestController::class, 'open'])->whereNumber('id')->middleware('feature:permintaan_barang,update');
    Route::post('item-requests/{id}/close', [ItemRequestController::class, 'close'])->whereNumber('id')->middleware('feature:permintaan_barang,update');
    Route::post('item-requests/{id}/cancel', [ItemRequestController::class, 'cancel'])->whereNumber('id')->middleware('feature:permintaan_barang,update');

    // Perintah Pembayaran: eksekusi membuat Draft Pembayaran Pembelian per pemasok
    Route::post('payment-orders/{id}/open', [PaymentOrderController::class, 'open'])->whereNumber('id')->middleware('feature:perintah_pembayaran,update');
    Route::post('payment-orders/{id}/cancel', [PaymentOrderController::class, 'cancel'])->whereNumber('id')->middleware('feature:perintah_pembayaran,update');
    Route::post('payment-orders/{id}/execute', [PaymentOrderController::class, 'execute'])->whereNumber('id')->middleware(['feature:perintah_pembayaran,update', 'feature:pembayaran_pembelian,create']);

    // Ringkasan biaya bahan Pekerjaan Pesanan
    Route::get('work-orders/{id}/cost', [WorkOrderController::class, 'cost'])->whereNumber('id')->middleware('feature:pekerjaan_pesanan,view');
});
// ▲ SELESAI routes/api/stock_requests_orders.php
// ▼ MULAI routes/api/platform.php
// Publik: login (dibatasi 5x per menit per email dan IP)
Route::prefix('v1/auth')->group(function () {
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
});

Route::prefix('v1')->middleware(['auth:sanctum'])->group(function () {
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);

    // Tanpa konteks perusahaan
    Route::get('me/companies', [CompanyController::class, 'mine']);
    Route::post('companies', [CompanyController::class, 'store']);
    Route::post('session/company', [CompanyController::class, 'select']);

    // Wajib ada perusahaan aktif (header X-Company-Id atau session)
    Route::middleware('company')->group(function () {
        Route::get('company', [CompanyController::class, 'show']);
        Route::get('company/permissions', [CompanyController::class, 'permissions']);

        Route::get('settings', [SettingsController::class, 'show'])->middleware('feature:preferensi,view');
        Route::put('settings', [SettingsController::class, 'update'])->middleware('feature:khusus,ubah_preferensi');
    });
});
// ▲ SELESAI routes/api/platform.php
// ▼ MULAI routes/api/platform_access.php
Route::prefix('v1')->middleware(['auth:sanctum'])->group(function () {
    // Tanpa konteks perusahaan: menerima undangan
    Route::post('invitations/accept', [CompanyUserController::class, 'accept']);

    Route::middleware('company')->group(function () {
        // Akses Grup (UC-05): lihat = fitur akses_grup; ubah = hak khusus kelola_pengguna
        Route::get('access-groups', [AccessGroupController::class, 'index'])->middleware('feature:akses_grup,view');
        Route::get('access-groups/{id}', [AccessGroupController::class, 'show'])->middleware('feature:akses_grup,view');
        Route::post('access-groups', [AccessGroupController::class, 'store'])->middleware('feature:khusus,kelola_pengguna');
        Route::put('access-groups/{id}', [AccessGroupController::class, 'update'])->middleware('feature:khusus,kelola_pengguna');
        Route::delete('access-groups/{id}', [AccessGroupController::class, 'destroy'])->middleware('feature:khusus,kelola_pengguna');

        // Pengguna (UC-04)
        Route::get('users', [CompanyUserController::class, 'index'])->middleware('feature:pengguna,view');
        Route::post('users/invitations', [CompanyUserController::class, 'invite'])->middleware('feature:khusus,kelola_pengguna');
        Route::delete('users/invitations/{id}', [CompanyUserController::class, 'revokeInvitation'])->middleware('feature:khusus,kelola_pengguna');
        Route::put('users/{id}/role', [CompanyUserController::class, 'changeRole'])->middleware('feature:khusus,kelola_pengguna');
        Route::put('users/{id}/status', [CompanyUserController::class, 'setStatus'])->middleware('feature:khusus,kelola_pengguna');

        // Log Aktivitas (UC-09)
        Route::get('activity-logs', [ActivityLogController::class, 'index'])->middleware('feature:khusus,lihat_log');
    });
});
// ▲ SELESAI routes/api/platform_access.php
// ▼ MULAI routes/api/accounting.php
Route::prefix('v1')->middleware(['auth:sanctum', 'company'])->group(function () {
    // UC-07 Penomoran
    Route::get('numbering', [NumberingController::class, 'index'])->middleware('feature:penomoran,view');
    Route::put('numbering/{docType}', [NumberingController::class, 'update'])->middleware('feature:penomoran,update');

    // Tahun buku dan periode
    Route::get('fiscal-years', [PeriodController::class, 'index'])->middleware('feature:proses_akhir_bulan,view');
    Route::post('fiscal-years', [PeriodController::class, 'store'])->middleware('feature:proses_akhir_bulan,create');
    Route::post('periods/{id}/reopen', [PeriodController::class, 'reopen'])->middleware('feature:khusus,buka_kunci_periode'); // UC-14

    // Proses Akhir Bulan dan Tutup Tahun (ALG-11)
    Route::get('periods/{id}/close-check', [PeriodCloseController::class, 'check'])->whereNumber('id')->middleware('feature:proses_akhir_bulan,view');
    Route::get('periods/{id}/close-logs', [PeriodCloseController::class, 'logs'])->whereNumber('id')->middleware('feature:proses_akhir_bulan,view');
    Route::post('periods/{id}/close', [PeriodCloseController::class, 'close'])->whereNumber('id')->middleware('feature:khusus,tutup_periode');
    Route::get('fiscal-years/{id}/close-preview', [PeriodCloseController::class, 'yearPreview'])->whereNumber('id')->middleware('feature:proses_akhir_bulan,view');
    Route::post('fiscal-years/{id}/close', [PeriodCloseController::class, 'yearClose'])->whereNumber('id')->middleware('feature:khusus,tutup_periode');
    Route::post('fiscal-years/{id}/reopen', [PeriodCloseController::class, 'yearReopen'])->whereNumber('id')->middleware('feature:khusus,buka_kunci_periode');

    // UC-15 Akun Perkiraan
    Route::get('accounts', [AccountController::class, 'index'])->middleware('feature:akun_perkiraan,view');
    Route::post('accounts', [AccountController::class, 'store'])->middleware('feature:akun_perkiraan,create');
    Route::put('accounts/{id}', [AccountController::class, 'update'])->middleware('feature:akun_perkiraan,update');
    Route::delete('accounts/{id}', [AccountController::class, 'destroy'])->middleware('feature:akun_perkiraan,delete');

    // Akun default (Preferensi)
    Route::get('system-accounts', [SystemAccountController::class, 'index'])->middleware('feature:preferensi,view');
    Route::put('system-accounts/{key}', [SystemAccountController::class, 'update'])->middleware('feature:khusus,ubah_preferensi');

    // UC-10 Pajak (tarif berversi per tanggal berlaku) dan Syarat Pembayaran
    Route::get('tax-codes', [TaxCodeController::class, 'index'])->middleware('feature:pajak,view');
    Route::post('tax-codes', [TaxCodeController::class, 'store'])->middleware('feature:pajak,create');
    Route::put('tax-codes/{id}', [TaxCodeController::class, 'update'])->middleware('feature:pajak,update');
    Route::delete('tax-codes/{id}', [TaxCodeController::class, 'destroy'])->middleware('feature:pajak,delete');

    Route::get('payment-terms', [PaymentTermController::class, 'index'])->middleware('feature:syarat_pembayaran,view');
    Route::post('payment-terms', [PaymentTermController::class, 'store'])->middleware('feature:syarat_pembayaran,create');
    Route::put('payment-terms/{id}', [PaymentTermController::class, 'update'])->middleware('feature:syarat_pembayaran,update');
    Route::delete('payment-terms/{id}', [PaymentTermController::class, 'destroy'])->middleware('feature:syarat_pembayaran,delete');

    // UC-17 Jurnal Umum, koreksi, void (jurnal otomatis dokumen hanya dibatalkan lewat Void dokumen sumbernya)
    Route::get('journals', [JournalController::class, 'index'])->middleware('feature:jurnal_umum,view');
    Route::get('journals/{id}', [JournalController::class, 'show'])->whereNumber('id')->middleware('feature:jurnal_umum,view');
    Route::post('journals', [JournalController::class, 'store'])->middleware('feature:jurnal_umum,post');
    Route::post('journal-corrections', [JournalController::class, 'correct'])->middleware('feature:khusus,jurnal_koreksi');
    Route::post('journals/{id}/void', [JournalController::class, 'void'])->whereNumber('id')->middleware('feature:jurnal_umum,void');

    // UC-62/63 Posting dan Void dokumen akuntansi apa pun (hak dicek per dokumen oleh orkestrator)
    Route::post('documents/{docType}/{id}/post', [DocumentPostingController::class, 'post'])->whereNumber('id');
    Route::post('documents/{docType}/{id}/void', [DocumentPostingController::class, 'void'])->whereNumber('id');

    // UC-16 Saldo awal
    Route::get('opening-balances', [OpeningBalanceController::class, 'index'])->middleware('feature:jurnal_umum,view');
    Route::put('opening-balances', [OpeningBalanceController::class, 'update'])->middleware('feature:jurnal_umum,create');
    Route::post('opening-balances/post', [OpeningBalanceController::class, 'post'])->middleware('feature:jurnal_umum,post');
    Route::post('opening-balances/void', [OpeningBalanceController::class, 'void'])->middleware('feature:jurnal_umum,void');

    // UC-22 Histori Akun dan Neraca Saldo
    Route::get('reports/account-history', [LedgerReportController::class, 'accountHistory'])->middleware('feature:histori_akun,view');
    // 6B Laporan keuangan: hanya Owner/Admin/Akuntan (fitur laporan_keuangan, bukan daftar_laporan yang juga dimiliki Kasir/Gudang/Purchasing)
    Route::get('reports/trial-balance', [LedgerReportController::class, 'trialBalance'])->middleware('feature:laporan_keuangan,view');
    Route::get('reports/balance-sheet', [FinancialReportController::class, 'balanceSheet'])->middleware('feature:laporan_keuangan,view');
    Route::get('reports/income-statement', [FinancialReportController::class, 'incomeStatement'])->middleware('feature:laporan_keuangan,view');
    Route::get('reports/general-ledger', [FinancialReportController::class, 'generalLedger'])->middleware('feature:laporan_keuangan,view');
    // 6C Umur piutang/utang: Owner/Admin/Akuntan + Kasir (piutang) + Purchasing (utang)
    Route::get('reports/ar-aging', [AgingReportController::class, 'receivables'])->middleware('feature:umur_piutang,view');
    Route::get('reports/cash-flow', CashFlowController::class)->middleware('feature:laporan_keuangan,view');
    Route::get('reports/sales', [SalesPurchaseReportController::class, 'sales'])->middleware('feature:umur_piutang,view');
    Route::get('reports/purchases', [SalesPurchaseReportController::class, 'purchases'])->middleware('feature:umur_utang,view');
    Route::get('reports/ap-aging', [AgingReportController::class, 'payables'])->middleware('feature:umur_utang,view');
    // 6D Dashboard: widget ditentukan izin user di DashboardService
    Route::get('dashboard', [DashboardController::class, 'show'])->middleware('feature:dashboard,view');

    // 6A.5 Kotak Persetujuan (hak memutuskan dicek di ApprovalService) dan aturan approval (Owner/Admin)
    Route::get('approvals', [ApprovalController::class, 'index']);
    Route::post('approvals/{id}/approve', [ApprovalController::class, 'approve'])->whereNumber('id');
    Route::post('approvals/{id}/reject', [ApprovalController::class, 'reject'])->whereNumber('id');
    Route::post('approvals/{id}/cancel', [ApprovalController::class, 'cancel'])->whereNumber('id');
    Route::get('approval-rules', [ApprovalRuleController::class, 'index'])->middleware('feature:khusus,ubah_preferensi');
    Route::get('approval-rules/options', [ApprovalRuleController::class, 'options'])->middleware('feature:khusus,ubah_preferensi');
    Route::post('approval-rules', [ApprovalRuleController::class, 'store'])->middleware('feature:khusus,ubah_preferensi');
    Route::put('approval-rules/{id}', [ApprovalRuleController::class, 'update'])->whereNumber('id')->middleware('feature:khusus,ubah_preferensi');
    Route::delete('approval-rules/{id}', [ApprovalRuleController::class, 'deactivate'])->whereNumber('id')->middleware('feature:khusus,ubah_preferensi');
});
// ▲ SELESAI routes/api/accounting.php
// ▼ MULAI routes/api/cashbank.php
Route::prefix('v1')->middleware(['auth:sanctum', 'company'])->group(function () {
    // Master Rekening Kas/Bank (hak: Akun Perkiraan; daftar boleh dibaca pembuat dokumen Kas & Bank)
    Route::get('bank-accounts', [BankAccountController::class, 'index']);
    Route::post('bank-accounts', [BankAccountController::class, 'store'])->middleware('feature:akun_perkiraan,create');
    Route::put('bank-accounts/{id}', [BankAccountController::class, 'update'])->whereNumber('id')->middleware('feature:akun_perkiraan,update');
    Route::delete('bank-accounts/{id}', [BankAccountController::class, 'destroy'])->whereNumber('id')->middleware('feature:akun_perkiraan,delete');

    // Dokumen Kas & Bank: uri => [jenis dokumen, fitur RBAC]. Posting/Void lewat /documents/{docType}/{id}/post|void.
    $docs = [
        'cash-receipts' => ['cash_receipt', 'penerimaan'],         // UC-23
        'cash-payments' => ['cash_payment', 'pembayaran'],         // UC-24
        'bank-transfers' => ['bank_transfer', 'transfer_bank'],    // UC-25
        'expenses' => ['expense', 'pencatatan_beban'],             // UC-18
    ];

    foreach ($docs as $uri => [$doc, $fitur]) {
        Route::get($uri, [CashDocumentController::class, 'index'])->defaults('doc', $doc)->middleware("feature:{$fitur},view");
        Route::post($uri, [CashDocumentController::class, 'store'])->defaults('doc', $doc)->middleware("feature:{$fitur},create");
        Route::get("{$uri}/{id}", [CashDocumentController::class, 'show'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature:{$fitur},view");
        Route::put("{$uri}/{id}", [CashDocumentController::class, 'update'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature:{$fitur},update");
        Route::delete("{$uri}/{id}", [CashDocumentController::class, 'destroy'])->defaults('doc', $doc)->whereNumber('id')->middleware("feature:{$fitur},delete");
    }

    // Histori Bank
    Route::get('reports/bank-history/{id}', [BankHistoryController::class, 'show'])->whereNumber('id')->middleware('feature:histori_bank,view');
});
// ▲ SELESAI routes/api/cashbank.php
// ▼ MULAI routes/api/cashbank_reconciliation.php
// Rekonsiliasi Bank (UC-26 dan UC-27). Berkas CSV dipetakan di layar lalu disimpan lewat POST bank-statements (tanpa endpoint impor server). Hak: fitur rekening_koran dan rekonsiliasi_bank (Akuntan penuh; Owner penuh; Admin lihat).
Route::prefix('v1')->middleware(['auth:sanctum', 'company'])->group(function () {
    Route::get('bank-statements', [BankStatementController::class, 'index'])->middleware('feature:rekening_koran,view');
    Route::post('bank-statements', [BankStatementController::class, 'store'])->middleware('feature:rekening_koran,create');
    Route::get('bank-statements/{id}', [BankStatementController::class, 'show'])->whereNumber('id')->middleware('feature:rekening_koran,view');
    Route::delete('bank-statements/{id}', [BankStatementController::class, 'destroy'])->whereNumber('id')->middleware('feature:rekening_koran,delete');

    Route::get('bank-reconciliations', [BankReconciliationController::class, 'index'])->middleware('feature:rekonsiliasi_bank,view');
    Route::post('bank-reconciliations', [BankReconciliationController::class, 'store'])->middleware('feature:rekonsiliasi_bank,create');
    Route::get('bank-reconciliations/{id}', [BankReconciliationController::class, 'show'])->whereNumber('id')->middleware('feature:rekonsiliasi_bank,view');
    Route::delete('bank-reconciliations/{id}', [BankReconciliationController::class, 'destroy'])->whereNumber('id')->middleware('feature:rekonsiliasi_bank,delete');
    Route::get('bank-reconciliations/{id}/suggestions', [BankReconciliationController::class, 'suggestions'])->whereNumber('id')->middleware('feature:rekonsiliasi_bank,view');
    Route::post('bank-reconciliations/{id}/auto-match', [BankReconciliationController::class, 'autoMatch'])->whereNumber('id')->middleware('feature:rekonsiliasi_bank,update');
    Route::post('bank-reconciliations/{id}/matches', [BankReconciliationController::class, 'match'])->whereNumber('id')->middleware('feature:rekonsiliasi_bank,update');
    Route::delete('bank-reconciliations/{id}/matches/{itemId}', [BankReconciliationController::class, 'unmatch'])->whereNumber('id')->whereNumber('itemId')->middleware('feature:rekonsiliasi_bank,update');
    Route::post('bank-reconciliations/{id}/transactions', [BankReconciliationController::class, 'transaction'])->whereNumber('id')->middleware('feature:rekonsiliasi_bank,create');
    Route::post('bank-reconciliations/{id}/complete', [BankReconciliationController::class, 'complete'])->whereNumber('id')->middleware('feature:rekonsiliasi_bank,update');
    Route::post('bank-reconciliations/{id}/reopen', [BankReconciliationController::class, 'reopen'])->whereNumber('id')->middleware('feature:rekonsiliasi_bank,update');
});
// ▲ SELESAI routes/api/cashbank_reconciliation.php
// ▼ MULAI routes/api/stock.php
Route::prefix('v1')->middleware(['auth:sanctum', 'company'])->group(function () {
    // Master stok: uri => fitur RBAC. Jenis master dikirim ke controller lewat default 'res'.
    $masters = [
        'units' => 'satuan_barang',
        'brands' => 'merek_barang',
        'item-categories' => 'barang_jasa',
        'warehouses' => 'gudang',
        'items' => 'barang_jasa',
    ];
    foreach ($masters as $uri => $fitur) {
        Route::get($uri, [StockMasterController::class, 'index'])->defaults('res', $uri)->middleware("feature:{$fitur},view");
        Route::post($uri, [StockMasterController::class, 'store'])->defaults('res', $uri)->middleware("feature:{$fitur},create");
        Route::get("{$uri}/{id}", [StockMasterController::class, 'show'])->defaults('res', $uri)->whereNumber('id')->middleware("feature:{$fitur},view");
        Route::put("{$uri}/{id}", [StockMasterController::class, 'update'])->defaults('res', $uri)->whereNumber('id')->middleware("feature:{$fitur},update");
        Route::delete("{$uri}/{id}", [StockMasterController::class, 'destroy'])->defaults('res', $uri)->whereNumber('id')->middleware("feature:{$fitur},delete");
    }

    // UC-50 Penyesuaian Persediaan (Draft). Posting/Void: /documents/stock_adjustment/{id}/post|void
    Route::get('stock-adjustments', [StockAdjustmentController::class, 'index'])->middleware('feature:penyesuaian_persediaan,view');
    Route::post('stock-adjustments', [StockAdjustmentController::class, 'store'])->middleware('feature:penyesuaian_persediaan,create');
    Route::get('stock-adjustments/{id}', [StockAdjustmentController::class, 'show'])->whereNumber('id')->middleware('feature:penyesuaian_persediaan,view');
    Route::put('stock-adjustments/{id}', [StockAdjustmentController::class, 'update'])->whereNumber('id')->middleware('feature:penyesuaian_persediaan,update');
    Route::delete('stock-adjustments/{id}', [StockAdjustmentController::class, 'destroy'])->whereNumber('id')->middleware('feature:penyesuaian_persediaan,delete');

    // Saldo awal stok (draf). Posting/Void ikut Saldo Awal: POST /opening-balances/post dan /opening-balances/void
    Route::get('opening-stock', [OpeningStockController::class, 'index'])->middleware('feature:jurnal_umum,view');
    Route::put('opening-stock', [OpeningStockController::class, 'update'])->middleware('feature:jurnal_umum,create');

    // UC-53 Barang per Gudang dan Kartu Stok
    Route::get('reports/stock-by-warehouse', [StockReportController::class, 'perWarehouse'])->middleware('feature:barang_per_gudang,view');
    Route::get('reports/stock-card', [StockReportController::class, 'stockCard'])->middleware('feature:barang_per_gudang,view');

    // Step 7A: hitung ulang HPP transaksi mundur
    Route::get('stock/recalc/pending', [\App\Http\Controllers\Api\Stock\StockRecalcController::class, 'pending'])->middleware('feature:barang_per_gudang,view');
    Route::post('stock/recalc', [\App\Http\Controllers\Api\Stock\StockRecalcController::class, 'run'])->middleware('feature:penyesuaian_persediaan,view');
});
// ▲ SELESAI routes/api/stock.php
// ▼ MULAI routes/api/stock_opname_transfer.php
Route::prefix('v1')->middleware(['auth:sanctum', 'company'])->group(function () {
    // Pemindahan Barang (Draft). Posting/Void: /documents/stock_transfer/{id}/post|void
    Route::get('stock-transfers', [StockTransferController::class, 'index'])->middleware('feature:pemindahan_barang,view');
    Route::post('stock-transfers', [StockTransferController::class, 'store'])->middleware('feature:pemindahan_barang,create');
    Route::get('stock-transfers/{id}', [StockTransferController::class, 'show'])->whereNumber('id')->middleware('feature:pemindahan_barang,view');
    Route::put('stock-transfers/{id}', [StockTransferController::class, 'update'])->whereNumber('id')->middleware('feature:pemindahan_barang,update');
    Route::delete('stock-transfers/{id}', [StockTransferController::class, 'destroy'])->whereNumber('id')->middleware('feature:pemindahan_barang,delete');

    // Perintah Stok Opname (tanpa posting): buat + snapshot, lihat lembar hitung, batalkan
    Route::get('stock-opname-orders', [OpnameOrderController::class, 'index'])->middleware('feature:perintah_stok_opname,view');
    Route::post('stock-opname-orders', [OpnameOrderController::class, 'store'])->middleware('feature:perintah_stok_opname,create');
    Route::get('stock-opname-orders/{id}', [OpnameOrderController::class, 'show'])->whereNumber('id')->middleware('feature:perintah_stok_opname,view');
    Route::post('stock-opname-orders/{id}/cancel', [OpnameOrderController::class, 'cancel'])->whereNumber('id')->middleware('feature:perintah_stok_opname,update');

    // Hasil Stok Opname (Draft). Posting/Void: /documents/stock_opname_result/{id}/post|void
    Route::get('stock-opname-results', [OpnameResultController::class, 'index'])->middleware('feature:hasil_stok_opname,view');
    Route::post('stock-opname-results', [OpnameResultController::class, 'store'])->middleware('feature:hasil_stok_opname,create');
    Route::get('stock-opname-results/{id}', [OpnameResultController::class, 'show'])->whereNumber('id')->middleware('feature:hasil_stok_opname,view');
    Route::put('stock-opname-results/{id}', [OpnameResultController::class, 'update'])->whereNumber('id')->middleware('feature:hasil_stok_opname,update');
    Route::delete('stock-opname-results/{id}', [OpnameResultController::class, 'destroy'])->whereNumber('id')->middleware('feature:hasil_stok_opname,delete');
});
// ▲ SELESAI routes/api/stock_opname_transfer.php
// ▼ MULAI routes/api/sales.php
Route::prefix('v1')->middleware(['auth:sanctum', 'company'])->group(function () {
    // UC-28 Pelanggan
    Route::get('customers', [CustomerController::class, 'index'])->middleware('feature:pelanggan,view');
    Route::post('customers', [CustomerController::class, 'store'])->middleware('feature:pelanggan,create');
    Route::get('customers/{id}', [CustomerController::class, 'show'])->whereNumber('id')->middleware('feature:pelanggan,view');
    Route::put('customers/{id}', [CustomerController::class, 'update'])->whereNumber('id')->middleware('feature:pelanggan,update');

    // UC-33 Faktur Penjualan (draft). Posting/Void: POST documents/sales_invoice/{id}/post|void
    Route::get('sales-invoices', [SalesInvoiceController::class, 'index'])->middleware('feature:faktur_penjualan,view');
    Route::post('sales-invoices', [SalesInvoiceController::class, 'store'])->middleware('feature:faktur_penjualan,create');
    Route::get('sales-invoices/{id}', [SalesInvoiceController::class, 'show'])->whereNumber('id')->middleware('feature:faktur_penjualan,view');
    Route::put('sales-invoices/{id}', [SalesInvoiceController::class, 'update'])->whereNumber('id')->middleware('feature:faktur_penjualan,update');
    Route::delete('sales-invoices/{id}', [SalesInvoiceController::class, 'destroy'])->whereNumber('id')->middleware('feature:faktur_penjualan,delete');

    // Penerimaan Penjualan (draft + alokasi). Posting/Void: POST documents/sales_receipt/{id}/post|void
    Route::get('sales-receipts/open-invoices', [SalesReceiptController::class, 'openInvoices'])->middleware('feature:penerimaan_penjualan,view');
    Route::get('sales-receipts', [SalesReceiptController::class, 'index'])->middleware('feature:penerimaan_penjualan,view');
    Route::post('sales-receipts', [SalesReceiptController::class, 'store'])->middleware('feature:penerimaan_penjualan,create');
    Route::get('sales-receipts/{id}', [SalesReceiptController::class, 'show'])->whereNumber('id')->middleware('feature:penerimaan_penjualan,view');
    Route::put('sales-receipts/{id}', [SalesReceiptController::class, 'update'])->whereNumber('id')->middleware('feature:penerimaan_penjualan,update');
    Route::delete('sales-receipts/{id}', [SalesReceiptController::class, 'destroy'])->whereNumber('id')->middleware('feature:penerimaan_penjualan,delete');

    // UC-35 Retur Penjualan (draft). Posting/Void: POST documents/sales_return/{id}/post|void
    Route::get('sales-invoices/{id}/returnable-lines', [SalesReturnController::class, 'returnable'])->whereNumber('id')->middleware('feature:retur_penjualan,view');
    Route::get('sales-returns', [SalesReturnController::class, 'index'])->middleware('feature:retur_penjualan,view');
    Route::post('sales-returns', [SalesReturnController::class, 'store'])->middleware('feature:retur_penjualan,create');
    Route::get('sales-returns/{id}', [SalesReturnController::class, 'show'])->whereNumber('id')->middleware('feature:retur_penjualan,view');
    Route::put('sales-returns/{id}', [SalesReturnController::class, 'update'])->whereNumber('id')->middleware('feature:retur_penjualan,update');
    Route::delete('sales-returns/{id}', [SalesReturnController::class, 'destroy'])->whereNumber('id')->middleware('feature:retur_penjualan,delete');
});
// ▲ SELESAI routes/api/sales.php
// ▼ MULAI routes/api/purchasing.php
Route::prefix('v1')->middleware(['auth:sanctum', 'company'])->group(function () {
    // UC-38 Pemasok
    Route::get('suppliers', [SupplierController::class, 'index'])->middleware('feature:pemasok,view');
    Route::post('suppliers', [SupplierController::class, 'store'])->middleware('feature:pemasok,create');
    Route::get('suppliers/{id}', [SupplierController::class, 'show'])->whereNumber('id')->middleware('feature:pemasok,view');
    Route::put('suppliers/{id}', [SupplierController::class, 'update'])->whereNumber('id')->middleware('feature:pemasok,update');

    // UC-42 Faktur Pembelian (draft). Posting/Void: POST documents/purchase_invoice/{id}/post|void
    Route::get('purchase-invoices', [PurchaseInvoiceController::class, 'index'])->middleware('feature:faktur_pembelian,view');
    Route::post('purchase-invoices', [PurchaseInvoiceController::class, 'store'])->middleware('feature:faktur_pembelian,create');
    Route::get('purchase-invoices/{id}', [PurchaseInvoiceController::class, 'show'])->whereNumber('id')->middleware('feature:faktur_pembelian,view');
    Route::put('purchase-invoices/{id}', [PurchaseInvoiceController::class, 'update'])->whereNumber('id')->middleware('feature:faktur_pembelian,update');
    Route::delete('purchase-invoices/{id}', [PurchaseInvoiceController::class, 'destroy'])->whereNumber('id')->middleware('feature:faktur_pembelian,delete');

    // UC-44 Pembayaran Pembelian (draft + alokasi). Posting/Void: POST documents/purchase_payment/{id}/post|void
    Route::get('purchase-payments/open-invoices', [PurchasePaymentController::class, 'openInvoices'])->middleware('feature:pembayaran_pembelian,view');
    Route::get('purchase-payments', [PurchasePaymentController::class, 'index'])->middleware('feature:pembayaran_pembelian,view');
    Route::post('purchase-payments', [PurchasePaymentController::class, 'store'])->middleware('feature:pembayaran_pembelian,create');
    Route::get('purchase-payments/{id}', [PurchasePaymentController::class, 'show'])->whereNumber('id')->middleware('feature:pembayaran_pembelian,view');
    Route::put('purchase-payments/{id}', [PurchasePaymentController::class, 'update'])->whereNumber('id')->middleware('feature:pembayaran_pembelian,update');
    Route::delete('purchase-payments/{id}', [PurchasePaymentController::class, 'destroy'])->whereNumber('id')->middleware('feature:pembayaran_pembelian,delete');

    // UC-45 Retur Pembelian (draft). Posting/Void: POST documents/purchase_return/{id}/post|void
    Route::get('purchase-invoices/{id}/returnable-lines', [PurchaseReturnController::class, 'returnable'])->whereNumber('id')->middleware('feature:retur_pembelian,view');
    Route::get('purchase-returns', [PurchaseReturnController::class, 'index'])->middleware('feature:retur_pembelian,view');
    Route::post('purchase-returns', [PurchaseReturnController::class, 'store'])->middleware('feature:retur_pembelian,create');
    Route::get('purchase-returns/{id}', [PurchaseReturnController::class, 'show'])->whereNumber('id')->middleware('feature:retur_pembelian,view');
    Route::put('purchase-returns/{id}', [PurchaseReturnController::class, 'update'])->whereNumber('id')->middleware('feature:retur_pembelian,update');
    Route::delete('purchase-returns/{id}', [PurchaseReturnController::class, 'destroy'])->whereNumber('id')->middleware('feature:retur_pembelian,delete');
});
// ▲ SELESAI routes/api/purchasing.php
// ▼ MULAI routes/api/fixedassets.php
// Aset Tetap (Tahap 7D). Menjalankan penyusutan = hak khusus tutup_periode (Owner, Akuntan), seperti Proses Akhir Bulan.
Route::prefix('v1')->middleware(['auth:sanctum', 'company'])->group(function () {
    Route::get('asset-categories', [AssetCategoryController::class, 'index'])->middleware('feature:kategori_aset,view');
    Route::post('asset-categories', [AssetCategoryController::class, 'store'])->middleware('feature:kategori_aset,create');
    Route::get('asset-categories/{id}', [AssetCategoryController::class, 'show'])->whereNumber('id')->middleware('feature:kategori_aset,view');
    Route::put('asset-categories/{id}', [AssetCategoryController::class, 'update'])->whereNumber('id')->middleware('feature:kategori_aset,update');
    Route::delete('asset-categories/{id}', [AssetCategoryController::class, 'destroy'])->whereNumber('id')->middleware('feature:kategori_aset,delete');

    Route::get('fixed-assets', [FixedAssetController::class, 'index'])->middleware('feature:aset_tetap,view');
    Route::post('fixed-assets', [FixedAssetController::class, 'store'])->middleware('feature:aset_tetap,create');
    Route::get('fixed-assets/{id}', [FixedAssetController::class, 'show'])->whereNumber('id')->middleware('feature:aset_tetap,view');
    Route::put('fixed-assets/{id}', [FixedAssetController::class, 'update'])->whereNumber('id')->middleware('feature:aset_tetap,update');
    Route::delete('fixed-assets/{id}', [FixedAssetController::class, 'destroy'])->whereNumber('id')->middleware('feature:aset_tetap,delete');
    Route::get('fixed-assets/{id}/schedule', [FixedAssetController::class, 'schedule'])->whereNumber('id')->middleware('feature:aset_tetap,view');

    Route::get('periods/{id}/depreciation-preview', [DepreciationController::class, 'preview'])->whereNumber('id')->middleware('feature:aset_tetap,view');
    Route::post('periods/{id}/depreciation', [DepreciationController::class, 'run'])->whereNumber('id')->middleware('feature:khusus,tutup_periode');

    // Disposisi Aset Tetap (7D-2, UC-57). Posting/Void: POST documents/asset_disposal/{id}/post|void (hak post/void per dokumen).
    Route::get('asset-disposals', [AssetDisposalController::class, 'index'])->middleware('feature:disposisi_aset_tetap,view');
    Route::get('asset-disposals/preview', [AssetDisposalController::class, 'preview'])->middleware('feature:disposisi_aset_tetap,view');
    Route::post('asset-disposals', [AssetDisposalController::class, 'store'])->middleware('feature:disposisi_aset_tetap,create');
    Route::get('asset-disposals/{id}', [AssetDisposalController::class, 'show'])->whereNumber('id')->middleware('feature:disposisi_aset_tetap,view');
    Route::put('asset-disposals/{id}', [AssetDisposalController::class, 'update'])->whereNumber('id')->middleware('feature:disposisi_aset_tetap,update');
    Route::delete('asset-disposals/{id}', [AssetDisposalController::class, 'destroy'])->whereNumber('id')->middleware('feature:disposisi_aset_tetap,delete');

    // Perubahan Aset Tetap (7D-3b2). Posting/Void: POST documents/asset_change/{id}/post|void.
    Route::get('asset-changes', [AssetChangeController::class, 'index'])->middleware('feature:perubahan_aset_tetap,view');
    Route::get('asset-changes/preview', [AssetChangeController::class, 'preview'])->middleware('feature:perubahan_aset_tetap,view');
    Route::post('asset-changes', [AssetChangeController::class, 'store'])->middleware('feature:perubahan_aset_tetap,create');
    Route::get('asset-changes/{id}', [AssetChangeController::class, 'show'])->whereNumber('id')->middleware('feature:perubahan_aset_tetap,view');
    Route::put('asset-changes/{id}', [AssetChangeController::class, 'update'])->whereNumber('id')->middleware('feature:perubahan_aset_tetap,update');
    Route::delete('asset-changes/{id}', [AssetChangeController::class, 'destroy'])->whereNumber('id')->middleware('feature:perubahan_aset_tetap,delete');

    // Lokasi Aset, Pindah Aset, Aset per Lokasi (7D-3a).
    Route::get('asset-locations', [AssetLocationController::class, 'index'])->middleware('feature:pindah_aset,view');
    Route::post('asset-locations', [AssetLocationController::class, 'store'])->middleware('feature:pindah_aset,create');
    Route::get('asset-locations/{id}', [AssetLocationController::class, 'show'])->whereNumber('id')->middleware('feature:pindah_aset,view');
    Route::put('asset-locations/{id}', [AssetLocationController::class, 'update'])->whereNumber('id')->middleware('feature:pindah_aset,update');
    Route::delete('asset-locations/{id}', [AssetLocationController::class, 'destroy'])->whereNumber('id')->middleware('feature:pindah_aset,delete');
    Route::get('asset-location-report', [AssetLocationController::class, 'report'])->middleware('feature:aset_per_lokasi,view');
    Route::get('asset-transfers', [AssetLocationController::class, 'transfers'])->middleware('feature:pindah_aset,view');
    Route::post('asset-transfers', [AssetLocationController::class, 'move'])->middleware('feature:pindah_aset,create');
});
// ▲ SELESAI routes/api/fixedassets.php
// ▼ MULAI routes/api/hr.php
Route::prefix('v1')->middleware(['auth:sanctum', 'company'])->group(function () {
    // Posting/Void Pencatatan Gaji: POST documents/payroll_run/{id}/post|void
    $crud = [
        ['contacts', ContactController::class, 'kontak'],              // UC-10 (Kontak)
        ['employees', EmployeeController::class, 'karyawan'],           // UC-11
        ['salary-components', SalaryComponentController::class, 'gaji_tunjangan'],
        ['payroll-runs', PayrollRunController::class, 'pencatatan_gaji'], // UC-19 (draft)
        ['recurring-templates', RecurringController::class, 'transaksi_berulang'], // UC-12
    ];
    foreach ($crud as [$path, $ctl, $feat]) {
        Route::get($path, [$ctl, 'index'])->middleware("feature:{$feat},view");
        Route::post($path, [$ctl, 'store'])->middleware("feature:{$feat},create");
        Route::get("{$path}/{id}", [$ctl, 'show'])->whereNumber('id')->middleware("feature:{$feat},view");
        Route::put("{$path}/{id}", [$ctl, 'update'])->whereNumber('id')->middleware("feature:{$feat},update");
        Route::delete("{$path}/{id}", [$ctl, 'destroy'])->whereNumber('id')->middleware("feature:{$feat},delete");
    }
    Route::post('recurring-templates/{id}/run', [RecurringController::class, 'run'])->whereNumber('id')->middleware('feature:transaksi_berulang,update');
});
// ▲ SELESAI routes/api/hr.php
// ▼ MULAI routes/api/integration.php
// Awalan 'api' dan middleware 'api' berasal dari RouteServiceProvider (lewat routes/api/index.php).
// Publik: daftarkan URL ini sebagai Payment Notification URL di dashboard Midtrans.
Route::post('v1/webhooks/midtrans', MidtransWebhookController::class)->middleware('throttle:120,1');

// SA-13: notifikasi pembayaran LANGGANAN dari akun Midtrans platform. Daftarkan URL ini di dashboard Midtrans milik platform (bukan milik tenant).
Route::post('v1/webhooks/midtrans-platform', PlatformMidtransWebhookController::class)->middleware('throttle:120,1');

Route::prefix('v1')->middleware(['auth:sanctum', 'company'])->group(function () {
    // hak khusus "Atur integrasi" (Owner, Admin)
    Route::get('integrations/midtrans', [IntegrationController::class, 'show'])->middleware('feature:khusus,atur_integrasi');
    Route::put('integrations/midtrans', [IntegrationController::class, 'save'])->middleware('feature:khusus,atur_integrasi');

    Route::get('payment-links', [IntegrationController::class, 'links'])->middleware('feature:penerimaan_penjualan,view');
    Route::post('payment-links', [IntegrationController::class, 'createLink'])->middleware('feature:penerimaan_penjualan,create');
    Route::post('payment-links/{id}/sync', [IntegrationController::class, 'sync'])->whereNumber('id')->middleware('feature:penerimaan_penjualan,create');
});
// ▲ SELESAI routes/api/integration.php
// ▼ MULAI routes/api/checkin_toko.php
// Awalan 'api' dan middleware 'api' berasal dari RouteServiceProvider (lewat routes/api/index.php).
// Publik: kunci API toko di header X-Store-Key. Tanpa sesi, jadi tidak terkena CSRF.
Route::post('v1/store/orders', [StoreOrderController::class, 'store'])->middleware('throttle:120,1');

Route::prefix('v1')->middleware(['auth:sanctum', 'company'])->group(function () {
    Route::get('check-ins', [CheckInController::class, 'index'])->middleware('feature:check_in,view');
    Route::post('check-ins', [CheckInController::class, 'store'])->middleware('feature:check_in,create');
});
// ▲ SELESAI routes/api/checkin_toko.php
