# B30 Tahap 4 - Cetak PDF RAB Tahunan dan RAB Bulanan

Tanpa migrasi baru. RbacSeeder tidak perlu dijalankan ulang.

    php artisan optimize:clear
    composer dump-autoload
    php artisan test --filter="BudgetPrintWebTest|BudgetRealizationWebTest|BudgetMonthlyWebTest|BudgetPlanWebTest|BudgetRequestWebTest|BudgetMonitorWebTest|PermissionAuditWebTest|RbacTest"
