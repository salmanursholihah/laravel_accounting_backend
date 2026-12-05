# B30 Tahap 1: Divisi dan RAB Tahunan

## Pasang
1. Backup database, lalu salin isi zip ke root project (timpa berkas lama).
2. `php artisan migrate`
3. `php artisan optimize:clear` lalu `composer dump-autoload`
4. Seeder RBAC tidak perlu dijalankan ulang: RAB Tahunan memakai fitur `pengajuan_anggaran`, Divisi memakai fitur `pengguna`.
5. `php artisan test --filter="BudgetPlanWebTest|BudgetRequestWebTest|BudgetMonitorWebTest|PermissionAuditWebTest|RbacTest"`

## Pakai
1. Pengaturan > Divisi: buat divisi (kode + nama), tautkan tiap anggota ke satu divisi.
2. Buku Besar > RAB Tahunan > Susun RAB Tahunan. Isi item per kategori. Akuntan/Owner juga bisa mengisi kode akun.
3. Ajukan. Akuntan wajib mengisi kode akun semua item (di halaman RAB), lalu menyetujui. Owner menyetujui final.
4. RAB Tahunan final TIDAK menulis ke menu Anggaran. Ia menjadi acuan RAB Bulanan (tahap 2).

## Aturan
- Satu RAB Tahunan per divisi per tahun anggaran yang menunggu atau disetujui. Yang ditolak tidak menghalangi.
- Role pada `config/rab.php` > `tahunan.lintas_divisi` boleh memilih divisi mana pun; role lain terkunci ke divisinya.
- Role pada `tahunan.pengisi_akun` (Akuntan, Owner) boleh mengisi kode akun.
- RAB lama otomatis berjenis `ringkas` dan berjalan seperti sebelumnya (dokumen lama tidak diubah).

## Belum ada (tahap berikutnya)
- RAB Bulanan, aturan item sekali pakai, item di luar RAB, penulisan ke Anggaran (tahap 2 dan 3).
- Cetak PDF RAB Tahunan sesuai format Excel (tahap 4). Sementara itu tombol cetak disembunyikan untuk RAB Tahunan.
- Revisi RAB Tahunan yang sudah disetujui. Saat ini RAB final tidak bisa diubah dan tidak bisa diganti RAB lain pada tahun yang sama. Aturannya akan ditentukan bersama tahap 2, karena berkaitan dengan item yang sudah dipakai bulanan.
