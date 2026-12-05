# B30: Divisi, RAB Tahunan, RAB Bulanan (tahap 1 dan 2, kumulatif)

## Pasang
1. Backup database, lalu salin isi zip ke root project (timpa berkas lama).
2. `php artisan migrate` (tahap 2 tidak menambah migrasi; kolom sudah dibuat di tahap 1).
3. `php artisan optimize:clear` lalu `composer dump-autoload`.
4. Tidak perlu `RbacSeeder`: RAB Tahunan/Bulanan memakai fitur `pengajuan_anggaran`, Divisi memakai fitur `pengguna`.
5. `php artisan test --filter="BudgetMonthlyWebTest|BudgetPlanWebTest|BudgetRequestWebTest|BudgetMonitorWebTest|PermissionAuditWebTest|RbacTest"`

## Alur
1. Pengaturan > Divisi: buat divisi, tautkan anggota ke satu divisi.
2. Buku Besar > RAB Tahunan: susun item, ajukan. Akuntan melengkapi kode akun, lalu Owner final. Tidak menulis ke Anggaran.
3. Buku Besar > RAB Bulanan: pilih divisi dan tahun, centang item RAB Tahunan yang dibutuhkan bulan itu (harga/volume boleh disesuaikan), tambah item di luar RAB bila perlu, lalu ajukan (Akuntan, lalu Owner final).
4. Saat final, jumlah per akun DITAMBAHKAN ke menu Anggaran bulan itu dengan nama "RAB {tahun} - {nama divisi}".

## Aturan RAB Bulanan
- Wajib ada RAB Tahunan final untuk divisi dan tahun itu.
- Tiap item RAB Tahunan hanya boleh dipakai sekali. Item terkunci saat RAB Bulanan diajukan (menunggu atau disetujui) dan dilepas bila ditolak atau ditarik. RAB Bulanan yang ditolak tidak bisa diajukan ulang bila itemnya sudah dipakai RAB lain; ubah dulu (item yang sudah dipakai tidak muncul lagi di pilihan).
- Item di luar RAB ditandai "DI LUAR RAB"; kode akunnya wajib diisi (Akuntan/Owner) sebelum disetujui, dan ikut menambah Anggaran.
- RAB Bulanan boleh tidak dibuat pada bulan yang tidak butuh barang. Beberapa RAB Bulanan pada bulan yang sama diperbolehkan.
- Cadangan tak terduga hanya informasi di RAB Tahunan; tidak ditulis ke Anggaran.

## Belum ada
- Ringkasan sisa RAB Tahunan, filter Monitor Anggaran per divisi, dan penandaan item di luar RAB di Monitor (tahap 3).
- Cetak PDF RAB Tahunan dan RAB Bulanan sesuai format Excel (tahap 4). Tombol cetak disembunyikan untuk keduanya.
- Revisi RAB Tahunan yang sudah final.
