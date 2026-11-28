# Batch 14: perbaikan skema Midtrans + halaman SmartLink e-Payment

Zip ini TIDAK menimpa routes/web/panel.php maupun Navigation.php. Tambahkan sendiri dua hal di bawah.

## 1. Berkas yang menimpa (perbaikan service, hasil cek skema Anda)

- app/Services/Integration/IntegrationConfigService.php  (kredensial_terenkripsi)
- app/Services/Integration/PaymentLinkService.php        (sales_invoice_id, sales_receipt_id)
- app/Services/Integration/MidtransNotificationHandler.php (sales_invoice_id, sales_receipt_id, webhook_events: status_event, received/done/failed, diproses_pada)

Kalau Anda sudah mengubah ketiganya, terapkan manual: ganti nama kolom di atas. Jawaban API tetap memakai kunci invoice_id dan receipt_id.

## 2. Migrasi baru

database/migrations/2026_11_28_000001_align_midtrans_tables.php mengubah kolom status di payment_gateway_transactions dan
integration_configs dari enum lama menjadi VARCHAR dan memetakan nilai lama. Jalankan: php artisan migrate

## 3. routes/web/panel.php

Tambah di bagian use:

use App\Http\Controllers\Web\CashBank\EPaymentController;

Tambah di dalam grup route panel:

Route::prefix('kas-bank/e-payment')->name('cashbank.epayment.')->group(function () {
    Route::get('/', [EPaymentController::class, 'index'])->middleware('feature.web:smartlink_e_payment,view')->name('index');
    Route::put('konfigurasi', [EPaymentController::class, 'saveConfig'])->middleware('feature.web:atur_integrasi,update')->name('config');
    Route::post('{id}/sinkron', [EPaymentController::class, 'sync'])->whereNumber('id')->middleware('feature.web:penerimaan_penjualan,create')->name('sync');
});

## 4. app/Support/Web/Navigation.php (grup Kas & Bank)

['label' => 'SmartLink e-Payment', 'route' => 'web.cashbank.epayment.index', 'match' => 'web.cashbank.epayment.*', 'fitur' => 'smartlink_e_payment'],

## 5. Jalankan

php artisan migrate
php artisan optimize:clear
php artisan test --filter=EPaymentWebTest
