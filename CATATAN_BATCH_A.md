# B31 Batch A - Tenggat usulan di Rekap RAB

Menimpa 5 berkas Tahap 3 milik rekap sendiri (tidak ada berkas RAB lama yang disentuh, tanpa migrasi, tanpa titik sambung baru):
- app/Services/Ledger/Budgets/BudgetRecapService.php (membaca BudgetDeadlineService::statusFor dan model BudgetDeadline dari Tahap 1)
- app/Services/Ledger/Budgets/BudgetRecapExport.php (kolom Tenggat di sheet "Belum Final")
- resources/views/pages/budget-recap/index.blade.php, print.blade.php
- tests/Feature/Web/BudgetRecapWebTest.php (+4 tes: tanpa deadline, lewat, belum lewat, dibuka kembali)

Aturan "Terlambat": tenggat sudah lewat DAN divisi belum dibuka kembali DAN RAB-nya belum diajukan (belum ada / draft / ditolak).
RAB yang sudah diajukan sebelum tenggat (menunggu persetujuan) tidak ditandai terlambat.

Perintah:
    php artisan optimize:clear
    php artisan test --filter=BudgetRecapWebTest
    php artisan test --filter=Budget
