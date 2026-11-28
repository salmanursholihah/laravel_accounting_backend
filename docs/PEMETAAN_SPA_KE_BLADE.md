# Pemetaan SPA Kasira -> Blade (panel Web)

Dibuat dari `public/kasira/js/features.js`. Diperbarui sampai **batch 20** (Toko Aplikasi, e-Faktur Coretax, Analisa AI, dan penghapusan SPA /app; batch 20 menunggu tes). Status disesuaikan dengan isi zip proyek (1.zip, 2.zip, 3.zip). Status 'Selesai' = ada halaman `/panel/...`. Hasil tes dicatat terpisah di bagian Verifikasi.

**Ringkasan:** 88 fitur terdaftar di SPA; **88 selesai** di Web, **0 belum**. Seluruh antarmuka web adalah Blade (/panel/*); SPA /app diganti pengalihan ke /panel.

> Catatan keputusan B18: SmartLink e-Banking dipetakan ke Virtual Account + QRIS Midtrans (keputusan pemilik proyek), jadi tidak ada sinkron mutasi rekening bank. Menunya tetap satu: Virtual Account. Bila sinkron mutasi dibutuhkan kelak, itu pekerjaan terpisah (butuh penyedia open banking).

> Catatan rekonsiliasi: versi sebelumnya (72/16) menandai **Barang Stok Minimum** sebagai Belum karena dugaan. Zip proyek menunjukkan halamannya sudah ada (`StockMinimumController`, rute `/panel/persediaan/stok-minimum`, menu, dan tautan di Daftar Laporan), jadi sekarang ditandai Selesai: total 73/15. Belum ada tes khusus untuk halaman ini di zip.

## Ringkasan per modul

| Modul | Total | Selesai | Belum |
|---|---|---|---|
| Pengaturan | 6 | 6 | 0 |
| Perusahaan | 12 | 12 | 0 |
| Buku Besar | 9 | 9 | 0 |
| Kas & Bank | 9 | 9 | 0 |
| Penjualan | 15 | 15 | 0 |
| Pembelian | 11 | 11 | 0 |
| Persediaan | 14 | 14 | 0 |
| Aset Tetap | 7 | 7 | 0 |
| Pajak | 2 | 2 | 0 |
| Laporan | 3 | 3 | 0 |

## Verifikasi tes (sepengetahuan percakapan)

- **Hijau di mesin Anda:** master Stok, Pelanggan, Pemasok, Syarat Pembayaran, Kode Pajak, Akun Perkiraan + Rekening Kas/Bank, Kontak, Karyawan, Gaji/Tunjangan, Laporan (`ReportWebTest`), Akses Grup, Aset per Lokasi, Pencatatan Gaji.
- **Hijau, batch 10-12 dan 14:** `AssetDocumentWebTest` (B10), `BankReconciliationWebTest` (B11), `PeriodCloseWebTest` (B12), dan `EPaymentWebTest` (B14, setelah rute, menu, dan hak `atur_integrasi` dibetulkan).
- **Belum terlihat hasilnya:** `PrintTemplateWebTest` (B13) dan `AssetTransferWebTest` (B9 setelah perbaikan 9a). Batch 1-6 (termasuk `PriceMastersWebTest` dan `AllocationDocumentWebTest`) statusnya dari laporan "selesai" Anda.
- **Tanpa tes khusus:** Barang Stok Minimum.
- **Hijau, batch 16:** `SupplierTransferWebTest` (7 tes, 41 assertion, termasuk jurnal seimbang dan void).
- **Hijau, batch 17:** 30 tes lulus (141 assertion): `BudgetWebTest` (6+1 tamu), `BudgetMonitorWebTest` (4), `BudgetTransferWebTest` (5), `FavoriteTransactionWebTest` (4), `TaxAssetCategoryWebTest` (4), `TaxInvoiceEmailWebTest` (6).
- **Hijau, batch 18:** `VirtualAccountWebTest` (11), `CheckInWebTest` (8), `EcommerceWebTest` (9 hijau + 1 perbaikan tes, lihat catatan). Satu tes (kunci API tampil sekali) merah karena kesalahan di tesnya, bukan di fitur; sudah diperbaiki.
- **Hijau, 27 Nov:** `PrintTemplateWebTest` (10), `OrderFulfillmentWebTest` (5), `AssetTransferWebTest` (6): 21 tes lulus.
- **Menunggu tes (B20):** `AppStoreWebTest`, `CtasWebTest`, `AiAnalysisWebTest`, serta `PaymentTermWebTest` dan `ExampleTest` (diubah: `/` dan `/app` kini mengalihkan ke `/panel`).

## Perlu tindakan di proyek (temuan dari zip)

1. **Desain Cetakan belum terpasang (diperbaiki skrip B15).** `PrintTemplateController`, view `pages/settings/print-templates`, dan `PrintTemplateWebTest` ada, tetapi rute `web.settings.print-templates.*` tidak ada di `routes/web/panel.php`, dan menunya tidak ada di `Navigation.php`. Itu sebabnya "Desain Cetakan" tidak muncul di sidebar. Tes B13 pasti merah sampai rute dipasang.
2. **Blok rute e-Payment ganda** di `routes/web/panel.php` (sekitar baris 167 dan 479, isinya sama). Hapus salah satu, lalu `php artisan optimize:clear`.
3. **Menu "SmartLink e-Payment"** di zip hanya satu baris, jadi duplikat menu sudah beres.
4. **Hak `atur_integrasi`** harus selalu dicek sebagai `khusus,atur_integrasi`. Pola yang sama berlaku untuk hak khusus lain (`tutup_periode`, `buka_kunci_periode`).

## Halaman Web di luar 88 fitur

| Halaman | Path | Batch |
|---|---|---|
| Rekening Kas/Bank | /panel/kas-bank/rekening | setelah Kode Pajak |
| Lokasi Aset | /panel/aset-tetap/lokasi | B9 |
| Tutup Tahun Buku | /panel/akuntansi/akhir-bulan (bagian Tutup Tahun) | B12 |

Pola: A=Dokumen alokasi, D=Dokumen header-baris, G=Matriks hak akses, I=Integrasi, M=Master, R=Laporan, S=Pengaturan, W=Wizard. Jenis: m=master, t=transaksi, l=laporan/lainnya, k=konfigurasi.


## Pengaturan

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| Preferensi | k | S | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Akses Grup | k | G | Selesai | /panel/pengaturan/akses-grup (B7) |
| Pengguna | k | M | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Penomoran | k | M | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Desain Cetakan | k | S | Selesai | /panel/pengaturan/desain-cetakan (B13, PrintTemplateService baru) - tes hijau |
| Toko Aplikasi | k | I | Selesai | /panel/pengaturan/toko-aplikasi (B20, katalog layanan + status per perusahaan, hak `accurate_store`) - menunggu tes |

## Perusahaan

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| Pajak | m | M | Selesai | /panel/pajak/kode-pajak |
| Syarat Pembayaran | m | M | Selesai | /panel/akuntansi/syarat-pembayaran |
| Pengiriman | m | M | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| FOB | m | M | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Gaji/Tunjangan | m | M | Selesai | /panel/perusahaan/gaji-tunjangan |
| Karyawan | m | M | Selesai | /panel/perusahaan/karyawan |
| Transaksi Berulang | t | M | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Proses Akhir Bulan | t | W | Selesai | /panel/akuntansi/akhir-bulan (B12) - tes hijau |
| Kontak | l | M | Selesai | /panel/perusahaan/kontak |
| Transaksi Favorit | l | M | Selesai | /panel/perusahaan/transaksi-favorit (B17, tabel favorite_transactions: nama + jenis dokumen) - tes hijau |
| Kalender | l | R | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Log Aktivitas | l | R | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |

## Buku Besar

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| Akun Perkiraan | m | M | Selesai | /panel/buku-besar/akun |
| Pencatatan Beban | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Pencatatan Gaji | t | D | Selesai | /panel/buku-besar/gaji (B8) |
| Jurnal Umum | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Monitor Anggaran | l | R | Selesai | /panel/buku-besar/monitor-anggaran (B17, anggaran aktif vs realisasi dari journal_lines) - tes hijau |
| Transfer Anggaran | t | A | Selesai | /panel/buku-besar/transfer-anggaran (B17, BudgetTransferService, tanpa jurnal, bisa dibatalkan) - tes hijau |
| Anggaran | k | M | Selesai | /panel/buku-besar/anggaran (B17, tabel budgets: nama, tahun, akun laba rugi, bulan, nominal) - tes hijau |
| Histori Akun | l | R | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Log Aktivitas Jurnal | l | R | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |

## Kas & Bank

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| Pembayaran | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Penerimaan | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Transfer Bank | t | A | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| SmartLink e-Banking | m | I | Selesai | Dipenuhi oleh halaman Virtual Account + QRIS (B18, keputusan: VA dan QRIS via Midtrans; tanpa sinkron mutasi). Hak yang dicek: `smartlink_virtual_account` |
| Rekening Koran | l | W | Selesai | /panel/kas-bank/rekening-koran (B11) - tes hijau |
| Histori Bank | l | R | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Rekonsiliasi Bank | l | W | Selesai | /panel/kas-bank/rekonsiliasi (B11) - tes hijau |
| SmartLink Virtual Account | l | I | Selesai | /panel/kas-bank/virtual-account (B18, VirtualAccountService: tagihan VA bca/bni/bri/permata/cimb dan QRIS lewat Midtrans Core API, memakai webhook B14, mengisi `virtual_accounts`) - tes hijau |
| SmartLink e-Payment | l | I | Selesai | /panel/kas-bank/e-payment (B14, skema Midtrans). `EPaymentWebTest` hijau setelah perbaikan hak `khusus,atur_integrasi` |

## Penjualan

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| Penawaran Penjualan | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Pesanan Penjualan | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Pengiriman Pesanan | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Uang Muka Penjualan | t | A | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Faktur Penjualan | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Penerimaan Penjualan | t | A | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Retur Penjualan | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Kategori Pelanggan | m | M | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Kategori Penjualan | m | M | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Pelanggan | m | M | Selesai | /panel/penjualan/pelanggan |
| Penyesuaian Harga/Diskon | k | M | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Komisi Penjual | k | M | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Target Penjualan | k | M | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| SmartLink e-Commerce | k | I | Selesai | /panel/penjualan/e-commerce (B18, toko online sendiri: koneksi + kunci API, `POST /api/v1/store/orders` -> Pesanan Penjualan Open, impor CSV). Koneksi marketplace belum - tes hijau |
| Check In | l | I | Selesai | /panel/penjualan/check-in (B18, CheckInService; API `/api/v1/check-ins` untuk Flutter) - tes hijau |

## Pembelian

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| Pesanan Pembelian | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Penerimaan Barang | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Uang Muka Pembelian | t | A | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Faktur Pembelian | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Pembayaran Pembelian | t | A | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Retur Pembelian | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Harga Pemasok | k | M | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Kategori Pemasok | m | M | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Pemasok | m | M | Selesai | /panel/pembelian/pemasok |
| Perintah Pembayaran | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Transfer Pemasok | l | A | Selesai | /panel/kas-bank/transfer-pemasok (B16: SupplierTransferService + posting Dr Utang, Dr Beban Admin Bank, Cr Bank). `SupplierTransferWebTest` hijau |

## Persediaan

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| Permintaan Barang | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Pemindahan Barang | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Penyesuaian Persediaan | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Pekerjaan Pesanan | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Penambahan Bahan Baku | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Perintah Stok Opname | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Hasil Stok Opname | t | D | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Barang & Jasa | m | M | Selesai | /panel/persediaan/barang |
| Gudang | m | M | Selesai | /panel/persediaan/gudang |
| Satuan Barang | m | M | Selesai | /panel/persediaan/satuan |
| Merek Barang | m | M | Selesai | /panel/persediaan/merek |
| Pemenuhan Pesanan | l | R | Selesai | /panel/persediaan/pemenuhan-pesanan (B15, dari kolom qty_terpenuhi/qty_sisa sales_orders_lines) - tes hijau |
| Barang per Gudang | l | R | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Barang Stok Minimum | l | M | Selesai | /panel/persediaan/stok-minimum (StockMinimumController, hak barang_stok_minimum) - belum ada tes khusus |

## Aset Tetap

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| Aset Tetap | m | M | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Kategori Aset | m | M | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Kategori Aset Tetap Pajak | m | M | Selesai | /panel/pajak/kategori-aset-tetap (B17, master referensi; belum dipakai perhitungan penyusutan) - tes hijau |
| Perubahan Aset Tetap | t | A | Selesai | /panel/aset-tetap/perubahan (B10) - tes hijau |
| Disposisi Aset Tetap | t | A | Selesai | /panel/aset-tetap/disposisi (B10) - tes hijau |
| Pindah Aset | t | A | Selesai | /panel/aset-tetap/pindah (B9) - tes hijau |
| Aset per Lokasi | l | R | Selesai | /panel/laporan/aset-per-lokasi (B7) |

## Pajak

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| e-Faktur CTAS | l | I | Selesai | /panel/pajak/e-faktur-coretax (B20, CtasInvoiceService: pemeriksaan kelengkapan + ekspor XML Coretax untuk diunggah manual; tanpa koneksi DJP) - menunggu tes; format XML perlu dicocokkan dengan templat DJP |
| Email Faktur Pajak | t | D | Selesai | /panel/pajak/email-faktur (B17, TaxInvoiceEmailService + TaxInvoiceMail; ringkasan faktur tanpa lampiran PDF) - tes hijau |

## Laporan

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| Daftar Laporan | l | R | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| SPT PPN / PPnBM | l | R | Selesai | Web, dikerjakan di batch 1-6 (path: lihat routes/web/panel.php) |
| Analisa AI | l | I | Selesai | /panel/laporan/analisa-ai (B20, AiAnalysisService: ringkasan agregat dikirim ke API Anthropic, kunci terenkripsi, riwayat di `ai_queries`) - menunggu tes |

## Sisa pekerjaan

Tidak ada fitur SPA yang belum punya halaman Web. Yang tersisa adalah pembersihan dan verifikasi:

| Pekerjaan | Catatan |
|---|---|
| Tes B20 | `AppStoreWebTest`, `CtasWebTest`, `AiAnalysisWebTest` belum dijalankan di mesin pemilik |
| Verifikasi XML Coretax | Cocokkan nama elemen, kode satuan, kode transaksi dengan templat impor DJP; uji satu faktur |
| Rute lama | 17 berkas `routes/*.php` (selain api.php, web.php, console.php, channels.php) tidak dimuat; hapus setelah `route:list` dicek |
| Controller lama | Folder controller modul (Accounting, CashBank, dll.) diduga sisa namespace lama; periksa satu per satu |
