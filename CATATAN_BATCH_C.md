# B31 Batch C - Dua keputusan terbuka dari Tahap 3 RAB

## Keputusan 1: nominal_sebelumnya RAB Bulanan  ->  TIDAK ADA PERUBAHAN KODE
RAB Bulanan final MENAMBAH nominal ke baris anggaran (BudgetRequestService::applyMonthly), tidak mengganti. Jadi tidak ada "nilai lama" yang
tertimpa; jejaknya cukup di dokumen RAB Bulanan itu sendiri (item per akun) dan entri Log Aktivitas 'apply' (baris baru/ditambah).
nominal_sebelumnya hanya relevan untuk RAB lama berjenis ringkas (yang mengganti nominal) dan itu sudah tersimpan.

## Keputusan 2: ganti nama divisi yang sudah punya anggaran  ->  NAMA DIKUNCI
Anggaran RAB Bulanan bernama "RAB {tahun} - {nama divisi}". Mengganti nama memecah anggaran dan merusak filter divisi di Monitor Anggaran.
Nama dikunci selama ada RAB Bulanan berstatus menunggu/disetujui pada divisi itu. Kode dan status aktif tetap bebas.

## Berkas baru
- app/Services/Ledger/Budgets/DivisionRenameGuard.php
- tests/Feature/Web/DivisionRenameGuardWebTest.php

## Titik sambung (1 berkas lama, tambahkan MANUAL)
app/Http/Controllers/Web/Settings/DivisionController.php, method update(), tepat SESUDAH blok pengecekan kode ganda dan SEBELUM $div->forceFill(...):

    if ($pesan = app(\App\Services\Ledger\Budgets\DivisionRenameGuard::class)->blocker($div, (string) $d['nama'])) {
        return back()->withInput()->withErrors(['form' => $pesan]);
    }

## Perintah
    php artisan optimize:clear
    php artisan test --filter=DivisionRenameGuardWebTest
    php artisan test --filter=BudgetPlanWebTest
