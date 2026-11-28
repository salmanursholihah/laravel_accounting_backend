# Batch 3: Pratinjau Jurnal, info limit/stok, Ajukan Persetujuan, periode terkunci

Poin analisis yang ditutup: 7 (Pratinjau Jurnal), 9 (limit kredit, stok/HPP per baris, "Ajukan Persetujuan"), 10 (peringatan periode terkunci).

## Pasang
1. Ekstrak zip ke akar proyek (folder berisi `artisan`).
2. `php pasang_batch_3.php`
   - Berhenti tanpa mengubah apa pun bila anchor tidak cocok. Aman dijalankan ulang. Cadangan: `*.bak-batch-3`.
   - Anchor tombol "Posting" di halaman show bersifat opsional: bila tidak cocok (mis. karena Batch 1-2 mengubahnya), installer melewatinya dan form tetap dipasang.
3. `php artisan view:clear && php artisan route:clear`
4. Tes: `php artisan test --filter="JournalPreviewWebTest|TradeDocumentWebTest|RoleMenuMatrixWebTest"`
   (`PermissionAuditWebTest` ikut bila mau; ada route baru).

## Yang berubah
- `PostingPreviewService` (baru): menjalankan urutan ALG-02 yang sama dengan posting (nomor, pajak, stok, mesin jurnal, 8 validasi), lalu **rollback penuh**. Tidak ada draft, nomor, jurnal, stok, audit, atau outbox yang tersisa. Untuk form yang belum disimpan, draft dibuat/diubah di dalam transaksi pratinjau lalu dibatalkan.
- Route baru (per dokumen alur Posting): `POST .../pratinjau-jurnal`, `GET .../{id}/pratinjau-jurnal`; `GET .../info-form` untuk semua dokumen Penjualan/Pembelian. Hak: `view` fitur dokumen; untuk pratinjau dari form, `create` (baru) atau `update` (ubah) dicek di controller.
- Form Faktur, Pengiriman, Retur, Penerimaan Barang, dan form dokumen stok bergaya Posting: tombol **Pratinjau Jurnal** di samping Simpan Draft. Form PO/Penawaran/Pesanan menampilkan "Dokumen ini tidak menghasilkan jurnal."
- Form Penjualan/Pembelian: kotak info (sisa limit kredit, piutang berjalan dan jatuh tempo; stok per baris, HPP hanya untuk hak `lihat_hpp`; merah bila qty melebihi stok pada Faktur Penjualan/Pengiriman).
- Halaman show Draft: tombol Pratinjau Jurnal, dan tombol Posting berubah menjadi **Ajukan Persetujuan** bila dokumen kena aturan approval.
- Pemilih tanggal: peringatan merah bila tanggal ada di periode terkunci, dan konfirmasi saat Simpan Draft.

## Uji manual 5 menit
1. Buka Faktur Penjualan baru, pilih pelanggan dan barang, klik Pratinjau Jurnal: tabel debit/kredit seimbang muncul. Cek di Jurnal Umum: tidak ada jurnal baru. Nomor faktur berikutnya tidak melompat.
2. Isi qty melebihi stok: kotak info merah, pratinjau menampilkan "Belum bisa diposting" dengan alasan.
3. Pilih tanggal di periode yang sudah ditutup: peringatan merah muncul.
4. Pelanggan dengan limit kredit: info sisa limit tampil. Login sebagai Kasir: HPP tidak tampil.
5. Draft yang memenuhi aturan approval: tombol di show berlabel Ajukan Persetujuan.

## Batasan yang disengaja
- Info limit/stok/HPP belum dipasang di form dokumen stok (tidak ada limit kredit; stok per baris menyusul bila diminta).
- Form mode "salin dari" (Pengiriman, Retur, Penerimaan Barang) tidak punya pemilih barang, jadi kotak info stok per baris tidak muncul di sana; Pratinjau Jurnal tetap bekerja.
- Perkiraan faktur di peringatan limit dihitung sebelum pajak dan hanya dari baris yang harganya diisi. Angka resmi tetap dari backend saat posting.
- Belum dijalankan oleh penyusun (sandbox tanpa MySQL/Laravel); sintaks PHP sudah dicek dan installer diuji pada salinan kode Anda (LF dan CRLF).

## Batalkan
Salin kembali setiap `*.bak-batch-3` ke nama aslinya, hapus berkas baru (4 berkas di atas + `tests/Feature/Web/JournalPreviewWebTest.php`), lalu `php artisan view:clear && php artisan route:clear`.
