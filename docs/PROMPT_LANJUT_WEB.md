# Prompt lanjut: rombak SPA Kasira (public/kasira) ke Blade (/panel)

Konteks tetap: arsitektur contoh (folder datar, service tipis, company_id lewat BelongsToCompany, RBAC per fitur).
Web controller hanya memanggil service yang sama dengan API. SPA /app jangan diubah/dihapus sampai domainnya selesai dan diuji.
Daftar kerja: docs/PEMETAAN_SPA_KE_BLADE.md (88 fitur, pola M/D/A/R/W/S/G/I). Perbarui kolom Status setiap selesai.

Cetakan:
- Master satu-per-satu: Syarat Pembayaran, Pelanggan, Pemasok.
- Master generik: StockMasterController + app/Support/Web/StockMasterScreens.php (tambah entri config + route, view ikut).

Selesai (19/88): Syarat Pembayaran, Pelanggan, Pemasok, Barang & Jasa, Gudang, Satuan Barang, Merek Barang, Kode Pajak, Akun Perkiraan + Rekening Kas/Bank (hijau); Kontak, Karyawan, Gaji/Tunjangan, Aset Tetap, Kategori Aset, Komisi Penjual, Target Penjualan, Transaksi Berulang, Penomoran, Pengguna (menunggu tes).

Urutan berikut (satu domain per sesi; setiap fitur: lint, cek statis rute/komponen, tes Web, perbarui tabel):
1. Master sisa pola M: Pengiriman, FOB, Kategori Pelanggan/Penjualan/Pemasok (tabel ada, service/model belum ada di tree ini),
   Transaksi Favorit, Kategori Aset Tetap Pajak, Harga Pemasok, Penyesuaian Harga/Diskon, Anggaran, Barang Stok Minimum.
2. Pola S/G: Preferensi, Desain Cetakan, Akses Grup.
3. Komponen baris dinamis (sekali, partial bersama), lalu dokumen D: Faktur Penjualan/Pembelian dulu.
4. Pola A (alokasi): Penerimaan/Pembayaran, Transfer Bank, Uang Muka.
5. Pola R (laporan) dan W (wizard: Proses Akhir Bulan, Rekening Koran, Rekonsiliasi).
6. Pengalihan menu SPA ke /panel per domain yang selesai; baru hapus JS-nya setelah diuji.
7. Fitur baru (Anggaran, Monitor Anggaran, Penyesuaian Harga/Diskon, lalu Could). Tahap 8 hanya dengan "IZIN STEP 8".

Aturan: tulis "belum dijalankan" bila tes belum jalan; satu commit per jenis penghapusan kode lama.
