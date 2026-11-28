# Batch 1-2

Isi: menu Log Aktivitas, label "Segera", halaman show dokumen (banner, tab, dialog Void).

## Pasang
1. Ekstrak isi zip ke akar proyek (folder yang berisi artisan). Berkas baru masuk ke tempatnya sendiri.
2. `php pasang_batch_1_2.php`  (mem-patch 4 berkas lama, cadangan `.bak-batch-1-2`)
3. `php artisan view:clear && php artisan config:clear`
4. Tes:
   `php artisan test --filter="DocumentDetailWebTest|RoleMenuMatrixWebTest|ApprovalInboxWebTest|ReportBatchAWebTest|PermissionAuditWebTest"`

## Uji manual (5 menit)
- Login Owner: panel Perusahaan harus punya kartu **Log Aktivitas**; login Kasir: kartu itu tidak ada.
- Panel Pengaturan/Kas & Bank/Penjualan/Pajak/Laporan: kartu integrasi berlabel **Segera** (tetap bisa diklik).
- Buka Faktur Penjualan Posted: banner biru, 5 tab (Detail, Jurnal, Dokumen Terkait, Pembayaran, Riwayat).
- Faktur yang sudah punya Penerimaan aktif: klik **Void…** -> dialog menampilkan nomor Penerimaan sebagai tautan, tombol Void nonaktif.
- Faktur tanpa turunan: isi alasan -> Void -> status Void, banner kuning, tab Jurnal menampilkan jurnal pembalik.

## Batal
Salin kembali berkas `.bak-batch-1-2` ke nama aslinya.
