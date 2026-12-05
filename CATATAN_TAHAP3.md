# B31 Tahap 3 - Rekap gabungan RAB Tahunan

Semua berkas BARU (tidak menimpa apa pun). Tanpa migrasi, tanpa tabel baru, tanpa paket composer baru.
Excel ditulis sendiri lewat ZipArchive (ekstensi `zip` PHP harus aktif; di XAMPP biasanya sudah).

## Berkas baru
- app/Services/Ledger/Budgets/BudgetRecapService.php  (query + agregasi, hanya baca)
- app/Services/Ledger/Budgets/BudgetRecapExport.php   (PDF DomPDF + XLSX)
- app/Http/Controllers/Web/Ledger/BudgetRecapController.php
- resources/views/pages/budget-recap/index.blade.php, print.blade.php
- routes/web/batch31.php
- tests/Feature/Web/BudgetRecapWebTest.php

## Titik sambung (2 berkas lama, tiap satu baris - tambahkan MANUAL)
1. routes/web/batch29.php, paling bawah file:

       require __DIR__ . '/batch31.php';

   Alasan: batch29 sudah berjalan di dalam grup 'company.web', jadi route baru ikut middleware dan awalan nama.
   Saya tidak menimpa batch29.php karena versi di komputer Anda sudah berubah oleh Tahap 1 dan 2.

2. app/Support/Web/Navigation.php, tepat di bawah baris 'RAB Bulanan':

       ['label' => 'Rekap RAB', 'route' => 'web.ledger.budget-recap.index', 'match' => 'web.ledger.budget-recap.*', 'fitur' => 'pengajuan_anggaran'],

   (Opsional) di PETA, di bawah 'Pengajuan Anggaran' => [3, 't']:

       'Rekap RAB' => [3, 'l'],

## Aturan
- Sumber: RAB Tahunan berstatus disetujui, belum digantikan revisi (digantikan_oleh_id kosong), pada tahun yang dipilih.
- Lihat: hak pengajuan_anggaran/view. Unduh Excel dan Cetak PDF: hak pengajuan_anggaran/print (Kasir tidak punya).
- Cakupan: role di config rab.tahunan.lintas_divisi (Owner, Akuntan, Admin) melihat semua divisi atau satu pilihan.
  Role lain HANYA divisi yang tertaut pada akunnya; ?divisi=lain diabaikan; tanpa tautan divisi = tidak melihat data.
- Matriks bulan = nilai item menurut bulan_rencana, tanpa cadangan; item tanpa bulan di kolom "Tanpa bulan".
- Total per divisi = subtotal + cadangan (sama dengan angka di PDF RAB).

## Perintah
    php artisan optimize:clear
    php artisan route:list --name=budget-recap
    php artisan test --filter=BudgetRecapWebTest
    php artisan test --filter=Budget
