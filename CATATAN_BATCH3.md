# Batch dokumen 3 (Persediaan + Perintah Pembayaran)

Delapan dokumen, satu controller: Permintaan Barang, Pemindahan Barang, Penyesuaian Persediaan, Perintah Stok Opname,
Hasil Stok Opname, Pekerjaan Pesanan, Penambahan Bahan Baku, Perintah Pembayaran.

File baru:
- app/Support/Web/StockDocScreens.php
- app/Http/Controllers/Web/Stock/StockDocumentController.php
- resources/views/pages/stock/documents/{index,form,show,pick,order-form}.blade.php
- tests/Feature/Web/StockDocumentWebTest.php (21 tes)

File yang ditimpa (gabungkan manual bila Anda mengubahnya sejak batch 2):
- routes/web/panel.php (tambah loop StockDocScreens + 2 use)
- app/Support/Web/Navigation.php (8 baris menu)
- app/Support/Web/LookupOptions.php (3 metode: runningWorkOrders, runningOpnameOrders, openPurchaseInvoices)

Jalankan: php artisan test --filter=StockDocumentWebTest
