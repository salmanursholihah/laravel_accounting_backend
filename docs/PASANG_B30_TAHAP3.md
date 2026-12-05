# B30 Tahap 3 - Ringkasan realisasi dan Monitor Anggaran

Tanpa migrasi baru. RbacSeeder tidak perlu dijalankan ulang.

    php artisan optimize:clear
    composer dump-autoload
    php artisan test --filter="BudgetRealizationWebTest|BudgetMonthlyWebTest|BudgetPlanWebTest|BudgetRequestWebTest|BudgetMonitorWebTest|PermissionAuditWebTest|RbacTest"
