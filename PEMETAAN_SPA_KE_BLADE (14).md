# Pemetaan SPA Kasira -> Blade (panel Web)

Dibuat dari `public/kasira/js/features.js`. Status 'Selesai' = ada halaman `/panel/...`; hijau/menunggu tes dijelaskan di bawah.

Total 88 fitur terdaftar di SPA; 70 selesai di Web, 18 belum. Sisa per pola: A=2, D=1, I=8, M=3, R=3, S=1, W=0.

Terverifikasi tes (hijau di mesin pengguna): Syarat Pembayaran, Pelanggan, Pemasok, master Stok, Kode Pajak, Akun Perkiraan + Rekening Kas/Bank, dan batch master 2 (Aset Tetap, Kategori Aset, Komisi Penjual, Target Penjualan, Transaksi Berulang, Penomoran, Pengguna; 65 tes lulus), dan batch dokumen 1 (Penerimaan, Pembayaran, Pencatatan Beban, Transfer Bank, Jurnal Umum; dilaporkan hijau setelah perbaikan parameter route `doc`).

Menunggu tes: batch 12 (Proses Akhir Bulan + Tutup Tahun = PeriodCloseWebTest), batch 11 (Rekening Koran, Rekonsiliasi Bank = BankReconciliationWebTest), batch 10 (Perubahan Aset Tetap, Disposisi Aset Tetap = AssetDocumentWebTest), batch 9 (Pindah Aset + Lokasi Aset = AssetTransferWebTest), batch 8 (Pencatatan Gaji = PayrollWebTest), batch 7 (Akses Grup, Aset per Lokasi = AccessGroupWebTest), batch laporan (Daftar Laporan, Histori Akun, Histori Bank, Barang per Gudang, SPT PPN, Log Aktivitas, Log Aktivitas Jurnal = ReportWebTest), batch master 4 (Harga Pemasok, Penyesuaian Harga/Diskon, Barang Stok Minimum = PriceMastersWebTest), batch dokumen 4 (Penerimaan Penjualan, Pembayaran Pembelian, Uang Muka Penjualan, Uang Muka Pembelian = AllocationDocumentWebTest), batch dokumen 3 (Permintaan Barang, Pemindahan Barang, Penyesuaian Persediaan, Perintah Stok Opname, Hasil Stok Opname, Pekerjaan Pesanan, Penambahan Bahan Baku, Perintah Pembayaran = StockDocumentWebTest), batch dokumen 2 (Penawaran, Pesanan, Pengiriman, Faktur, Retur penjualan; Pesanan, Penerimaan Barang, Faktur, Retur pembelian = TradeDocumentWebTest), Kontak, Karyawan, Gaji/Tunjangan (batch HR) dan batch master 3: Pengiriman, FOB, Kategori Pelanggan, Kategori Penjualan, Kategori Pemasok (SimpleMastersWebTest), Preferensi (PreferencesWebTest).


## Pengaturan

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| Preferensi | k | S | Selesai | /panel/pengaturan/preferensi (form tunggal; simpan butuh hak khusus ubah_preferensi) |
| Akses Grup | k | G | Selesai | /panel/pengaturan/akses-grup (daftar role, matriks hak per modul, tambah/ubah/hapus/salin; role bawaan hanya lihat; ubah butuh hak khusus kelola_pengguna) |
| Pengguna | k | M | Selesai | /panel/pengaturan/pengguna (daftar, undang + token sekali tampil, ubah role, aktif/nonaktif, batalkan undangan) |
| Penomoran | k | M | Selesai | /panel/akuntansi/penomoran (ubah prefix/format/reset per jenis dokumen) |
| Desain Cetakan | k | S | Belum | Pengaturan: form tunggal (belum ada service; logika di controller API) |
| Toko Aplikasi | k | I | Belum | Integrasi: halaman konfigurasi |

## Perusahaan

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| Pajak | m | M | Selesai | /panel/pajak/kode-pajak |
| Syarat Pembayaran | m | M | Selesai | /panel/akuntansi/syarat-pembayaran |
| Pengiriman | m | M | Selesai | /panel/perusahaan/pengiriman (akun biaya harus beban/HPP aktif) |
| FOB | m | M | Selesai | /panel/perusahaan/fob (penanggung jawab kirim penjual/pembeli) |
| Gaji/Tunjangan | m | M | Selesai | /panel/perusahaan/gaji-tunjangan |
| Karyawan | m | M | Selesai | /panel/perusahaan/karyawan |
| Transaksi Berulang | t | M | Selesai | /panel/perusahaan/transaksi-berulang (template isi dokumen berupa JSON sementara) |
| Proses Akhir Bulan | t | W | Selesai | /panel/akuntansi/akhir-bulan (daftar periode per tahun buku, checklist hanya baca, tutup periode berurutan dengan konfirmasi peringatan, riwayat; Tutup Tahun Buku dengan pratinjau jurnal penutup dan buka kembali; hak khusus tutup_periode / buka_kunci_periode). Langkah "Proses otomatis" SPA (hitung ulang HPP, penyusutan) belum ada di Web: jalankan dari menu masing-masing |
| Kontak | l | M | Selesai | /panel/perusahaan/kontak |
| Transaksi Favorit | l | M | Belum | Belum ada tabel; perlu keputusan skema |
| Kalender | l | R | Belum | Laporan: halaman filter + tabel (pakai service laporan) |
| Log Aktivitas | l | R | Selesai | /panel/laporan/log-aktivitas (hak khusus lihat_log; tidak ada di menu samping, ada di Daftar Laporan) |

## Buku Besar

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| Akun Perkiraan | m | M | Selesai | /panel/buku-besar/akun (pohon, tambah/ubah/hapus) + /panel/kas-bank/rekening (Rekening Kas/Bank, fitur sama) |
| Pencatatan Beban | t | D | Selesai | /panel/buku-besar/beban (Draft -> Posting -> Void; cara bayar kas/bank atau utang; PPN Masukan + no. faktur pajak) |
| Pencatatan Gaji | t | D | Selesai | /panel/buku-besar/gaji (periode gaji, baris karyawan atau isi otomatis dari semua karyawan aktif; komponen dari master karyawan; Draft -> Posting -> Void) |
| Jurnal Umum | t | D | Selesai | /panel/buku-besar/jurnal-umum (langsung Posted; Void = jurnal pembalik; Jurnal Koreksi belum di Web) |
| Monitor Anggaran | l | R | Belum | Laporan: halaman filter + tabel (pakai service laporan) |
| Transfer Anggaran | t | A | Belum | Dokumen alokasi: komponen baris + alokasi tagihan |
| Anggaran | k | M | Belum | Belum ada tabel anggaran di skema; perlu keputusan skema (periode, akun, nominal per bulan) |
| Histori Akun | l | R | Selesai | /panel/laporan/histori-akun (akun + periode, saldo berjalan, tautan ke jurnal) |
| Log Aktivitas Jurnal | l | R | Selesai | /panel/laporan/log-jurnal (riwayat posting/void jurnal) |

## Kas & Bank

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| Pembayaran | t | D | Selesai | /panel/kas-bank/pembayaran (Draft -> Posting -> Void) |
| Penerimaan | t | D | Selesai | /panel/kas-bank/penerimaan (Draft -> Posting -> Void) |
| Transfer Bank | t | A | Selesai | /panel/kas-bank/transfer (tanpa baris; biaya admin opsional; Draft -> Posting -> Void) |
| SmartLink e-Banking | m | I | Belum | Integrasi: halaman konfigurasi |
| Rekening Koran | l | W | Selesai | /panel/kas-bank/rekening-koran (wizard 2 langkah: unggah/tempel CSV + saldo + periode, lalu petakan kolom, format tanggal/angka, mode debit-kredit atau jumlah bertanda; tinjau; hapus bila belum direkonsiliasi) |
| Histori Bank | l | R | Selesai | /panel/laporan/histori-bank (rekening + periode, jenis dokumen, saldo berjalan) |
| Rekonsiliasi Bank | l | W | Selesai | /panel/kas-bank/rekonsiliasi (mulai dari rekening koran; cocok otomatis dengan toleransi hari, manual, buat transaksi dari baris koran; selesai/kunci, buka kembali dengan alasan, hapus sesi) |
| SmartLink Virtual Account | l | I | Belum | Integrasi: halaman konfigurasi |
| SmartLink e-Payment | l | I | Belum | Integrasi: halaman konfigurasi |

## Penjualan

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| Penawaran Penjualan | t | D | Selesai | /panel/penjualan/penawaran (Draft -> Open -> Tutup/Batal; tombol Jadikan Pesanan menyalin ke Pesanan draft) |
| Pesanan Penjualan | t | D | Selesai | /panel/penjualan/pesanan (Draft -> Open -> Tutup/Batal; tanpa jurnal) |
| Pengiriman Pesanan | t | D | Selesai | /panel/penjualan/pengiriman-pesanan (pilih Pesanan Open/Sebagian, isi qty kirim; Draft -> Posting -> Void) |
| Uang Muka Penjualan | t | A | Selesai | /panel/penjualan/uang-muka (opsional terkait Pesanan; Draft -> Posting -> Void) |
| Faktur Penjualan | t | D | Selesai | /panel/penjualan/faktur (baris barang/akun, harga, diskon, pajak; peringatan limit kredit; Draft -> Posting -> Void). Belum bisa menagih dari Pengiriman di Web |
| Penerimaan Penjualan | t | A | Selesai | /panel/penjualan/penerimaan-penjualan (alokasi ke faktur terbuka; kosong = otomatis saat Posting; Draft -> Posting -> Void) |
| Retur Penjualan | t | D | Selesai | /panel/penjualan/retur (pilih Faktur Posted, isi qty retur; kurangi piutang/kredit pelanggan) |
| Kategori Pelanggan | m | M | Selesai | /panel/penjualan/kategori-pelanggan (level harga default 1-10) |
| Kategori Penjualan | m | M | Selesai | /panel/penjualan/kategori-penjualan |
| Pelanggan | m | M | Selesai | /panel/penjualan/pelanggan |
| Penyesuaian Harga/Diskon | k | M | Selesai | /panel/penjualan/penyesuaian-harga (header + baris barang/kategori pelanggan/harga/diskon %/qty min; berlaku untuk semua atau per kategori) |
| Komisi Penjual | k | M | Selesai | /panel/penjualan/komisi (aturan komisi; hapus = nonaktifkan) |
| Target Penjualan | k | M | Selesai | /panel/penjualan/target (dengan capaian; hapus = nonaktifkan) |
| SmartLink e-Commerce | k | I | Belum | Integrasi: halaman konfigurasi |
| Check In | l | I | Belum | Integrasi: halaman konfigurasi |

## Pembelian

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| Pesanan Pembelian | t | D | Selesai | /panel/pembelian/pesanan (Draft -> Open -> Tutup/Batal) |
| Penerimaan Barang | t | D | Selesai | /panel/pembelian/penerimaan-barang (pilih PO Open/Sebagian, isi qty terima; Draft -> Posting -> Void) |
| Uang Muka Pembelian | t | A | Selesai | /panel/pembelian/uang-muka (opsional terkait Pesanan; Draft -> Posting -> Void) |
| Faktur Pembelian | t | D | Selesai | /panel/pembelian/faktur (no. faktur pemasok wajib; PPN Masukan dapat dikreditkan; Draft -> Posting -> Void) |
| Pembayaran Pembelian | t | A | Selesai | /panel/pembelian/pembayaran-pembelian (alokasi ke faktur terbuka; kosong = otomatis saat Posting; Draft -> Posting -> Void) |
| Retur Pembelian | t | D | Selesai | /panel/pembelian/retur (pilih Faktur Posted, isi qty retur) |
| Harga Pemasok | k | M | Selesai | /panel/pembelian/harga-pemasok (harga beli per pemasok per barang + masa berlaku; unik per tanggal berlaku) |
| Kategori Pemasok | m | M | Selesai | /panel/pembelian/kategori-pemasok |
| Pemasok | m | M | Selesai | /panel/pembelian/pemasok |
| Perintah Pembayaran | t | D | Selesai | /panel/pembelian/perintah-pembayaran (Draft -> Open -> Eksekusi/Batal; eksekusi membuat Draft Pembayaran Pembelian per pemasok, butuh rekening) |
| Transfer Pemasok | l | A | Belum | Dokumen alokasi: komponen baris + alokasi tagihan |

## Persediaan

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| Permintaan Barang | t | D | Selesai | /panel/persediaan/permintaan-barang (Draft -> Open -> Tutup/Batal; tanpa jurnal dan tanpa mutasi stok) |
| Pemindahan Barang | t | D | Selesai | /panel/persediaan/pemindahan-barang (gudang asal/tujuan; satu barang satu baris; Draft -> Posting -> Void) |
| Penyesuaian Persediaan | t | D | Selesai | /panel/persediaan/penyesuaian (selisih +/-; harga satuan hanya selisih plus; Draft -> Posting -> Void) |
| Pekerjaan Pesanan | t | D | Selesai | /panel/persediaan/pekerjaan-pesanan (tanpa BOM, bahan baku manual; Draft -> Posting -> Void). Penyelesaian pekerjaan belum di Web |
| Penambahan Bahan Baku | t | D | Selesai | /panel/persediaan/penambahan-bahan (pilih Pekerjaan Pesanan berjalan; Draft -> Posting -> Void) |
| Perintah Stok Opname | t | D | Selesai | /panel/persediaan/perintah-opname (snapshot qty sistem saat dibuat; langsung Berjalan; hanya bisa dibatalkan) |
| Hasil Stok Opname | t | D | Selesai | /panel/persediaan/hasil-opname (pilih Perintah berjalan, isi qty fisik; baris kosong = belum dihitung; Draft -> Posting -> Void) |
| Barang & Jasa | m | M | Selesai | /panel/persediaan/barang |
| Gudang | m | M | Selesai | /panel/persediaan/gudang |
| Satuan Barang | m | M | Selesai | /panel/persediaan/satuan |
| Merek Barang | m | M | Selesai | /panel/persediaan/merek |
| Pemenuhan Pesanan | l | R | Belum | Laporan: halaman filter + tabel (pakai service laporan) |
| Barang per Gudang | l | R | Selesai | /panel/laporan/barang-per-gudang (HPP dan nilai hanya untuk hak lihat_hpp) |
| Barang Stok Minimum | l | M | Selesai | /panel/persediaan/stok-minimum (daftar saldo vs minimum + atur minimum per barang per gudang) |

## Aset Tetap

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| Aset Tetap | m | M | Selesai | /panel/aset-tetap/aset (+ jadwal penyusutan di halaman ubah) |
| Kategori Aset | m | M | Selesai | /panel/aset-tetap/kategori |
| Kategori Aset Tetap Pajak | m | M | Belum | Belum ada tabel; perlu keputusan skema |
| Perubahan Aset Tetap | t | A | Selesai | /panel/aset-tetap/perubahan (renovasi, koreksi umur/residu; pratinjau jurnal; Draft -> Posting -> Void) |
| Disposisi Aset Tetap | t | A | Selesai | /panel/aset-tetap/disposisi (penjualan/penghapusan aset; pratinjau laba/rugi; satu disposisi aktif per aset; Draft -> Posting -> Void) |
| Pindah Aset | t | A | Selesai | /panel/aset-tetap/pindah (form pindah + riwayat; tanpa jurnal; hak pindah_aset). Master Lokasi Aset (pohon) di /panel/aset-tetap/lokasi |
| Aset per Lokasi | l | R | Selesai | /panel/laporan/aset-per-lokasi (jumlah, harga perolehan, nilai buku aset aktif per lokasi; tanpa roll-up ke induk) |

## Pajak

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| e-Faktur CTAS | l | I | Belum | Integrasi: halaman konfigurasi |
| Email Faktur Pajak | t | D | Belum | Dokumen header-baris: butuh komponen baris dinamis |

## Laporan

| Fitur | Jenis | Pola | Status | Halaman / catatan |
|---|---|---|---|---|
| Daftar Laporan | l | R | Selesai | /panel/laporan (hub tautan laporan menurut hak akses) |
| SPT PPN / PPnBM | l | R | Selesai | /panel/laporan/spt-ppn (rekap per masa pajak + rincian jurnal; bukan SPT final) |
| Analisa AI | l | I | Belum | Integrasi: halaman konfigurasi |

## Komponen bersama

- `StatementImport` (+ `BankStatementController`, view `pages/cashbank/statements/*`): wizard impor Rekening Koran. Berkas CSV dibaca di server (pemisah dikenali otomatis), baris sementara disimpan di sesi, pemetaan kolom dan format dipilih di langkah 2, lalu disimpan lewat `BankStatementService` (aturan saldo/periode tetap di service).
- `AssetDocScreens` + `AssetDocumentController` (+ view `pages/fixed-assets/docs/*`): satu controller untuk dokumen Aset Tetap (Perubahan, Disposisi): draf, pratinjau angka/jurnal dari service yang sama dengan API, Posting/Void dengan jalur persetujuan. Dokumen serupa berikutnya = satu entri konfigurasi, satu baris menu.
- `AllocDocScreens` + `AllocationDocumentController` (+ view `pages/alloc/documents/*`, `AllocLookup`): satu controller untuk dokumen alokasi. Mode `alloc` (Penerimaan Penjualan, Pembayaran Pembelian: pilih kontak, tabel faktur terbuka dengan nominal alokasi, tombol isi otomatis; kosong = otomatis saat Posting) dan `dp` (Uang Muka, opsional terkait pesanan). Transfer Pemasok belum: belum ada service/handler di backend.
- `x-form.lines` (resources/views/components/form/lines.blade.php): tabel baris dinamis (tambah/hapus baris, total, cek seimbang). Dipakai Penerimaan, Pembayaran, Beban, Jurnal Umum; siap dipakai dokumen header-baris lain.
- `CashDocScreens` + `CashDocumentController`: satu controller untuk dokumen Kas & Bank; dokumen baru = satu entri konfigurasi.
- `TradeDocScreens` + `TradeDocumentController` (+ view `pages/trade/documents/*`): satu controller untuk dokumen Penjualan & Pembelian. Dua alur: `open` (Penawaran, Pesanan: Draft -> Open -> Tutup/Batal) dan `post` (Draft -> Posting -> Void). Dua mode: `free` (baris barang/akun bebas) dan `source` (dokumen turunan: pilih sumber lalu isi qty per baris sumber; Pengiriman, Penerimaan Barang, Retur). Dokumen header-baris berikutnya (mis. Permintaan Barang, Perintah Pembayaran) = satu entri konfigurasi, satu baris menu.
- `StockDocScreens` + `StockDocumentController` (+ view `pages/stock/documents/*`): satu controller untuk dokumen Persediaan dan Perintah Pembayaran. Tiga alur: `open` (Permintaan Barang, Perintah Pembayaran: Draft -> Open -> Tutup/Batal/Eksekusi), `post` (Pemindahan, Penyesuaian, Hasil Opname, Pekerjaan Pesanan, Penambahan Bahan: Draft -> Posting -> Void) dan `order` (Perintah Stok Opname). Tiga mode: `lines` (baris lewat `x-form.lines`, kolom dari konfigurasi), `order` (formulir snapshot opname) dan `opname` (pilih Perintah lalu isi qty fisik). Dokumen header-baris Persediaan berikutnya = satu entri konfigurasi di `StockDocScreens`, satu baris menu.
- Aturan baris pajak: kosong = ikut pengaturan barang; pilihan "Tanpa pajak" mengirim `null` sengaja.
