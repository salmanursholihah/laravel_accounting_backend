# Batch 4: Ekspor PDF/Excel laporan + tautan Jurnal ke dokumen sumber

## Isi
1. **Ekspor PDF dan Excel** di 8 laporan: Neraca, Laba Rugi, Neraca Saldo, Buku Besar, Arus Kas, Umur Piutang, Umur Utang, Histori Akun.
   Tombol "PDF" dan "Excel" muncul di samping "Cetak"; filter yang sedang dipakai ikut terbawa.
   - Angka berasal dari controller laporan yang sama dengan layar (filter, hak akses, dan hasil identik).
   - Excel menyimpan angka sebagai **angka sungguhan** (bisa dijumlah), bukan teks "Rp 1.234".
   - Hak akses sama dengan halaman laporannya (`laporan_keuangan`, `umur_piutang`, `umur_utang`, `histori_akun`).
   - Buku Besar dan Histori Akun berhalaman: ekspor menggabungkan semua halaman.
   - Batas baris: PDF 1.000, Excel 10.000 (diukur: DomPDF 1.000 baris x 8 kolom memakai sekitar 260 MB; 1.500 baris melewati 512 MB). Bila terpotong, ada catatan di berkas. Untuk data besar pakai Excel atau persempit tanggal.
2. **Jurnal menautkan ke dokumen sumber** (poin 12, bagian yang belum ada): halaman Jurnal menampilkan "Dokumen sumber: Faktur Penjualan INV-001" sebagai tautan, bila Anda punya hak lihat dokumen itu. Tanpa hak, hanya nama jenis dokumennya.

Catatan poin 12: klik angka dari laporan ke Histori Akun, lalu ke Jurnal, **sudah ada** di kode Anda sebelum batch ini. Batch ini hanya menambah langkah terakhirnya (Jurnal ke dokumen sumber).

## Belum termasuk (sengaja)
- Ekspor untuk Kartu Stok, Histori Bank, SPT PPN, Barang per Gudang, Aset per Lokasi. Pola yang sama, tinggal menambah satu baris di `ReportExportController::REPORTS`.
- Klik angka di Arus Kas dan Umur Piutang/Utang (angka hasil olahan, tidak punya satu akun tujuan).

## Pasang
1. Pasang paket (sekali saja):
   `composer require dompdf/dompdf phpoffice/phpspreadsheet`
   (butuh ekstensi PHP gd, zip, mbstring, dom, xml; di XAMPP/Laragon biasanya sudah aktif)
2. Ekstrak zip ke akar proyek (folder berisi artisan).
3. `php pasang_batch_4.php`
4. `php artisan view:clear && php artisan route:clear`
5. `php artisan test --filter=ReportExportWebTest`

Installer berhenti tanpa mengubah apa pun bila anchor wajib (`routes/web/panel.php`) tidak cocok, atau paket composer belum ada. View yang anchor-nya tidak cocok dilewati dan dilaporkan; ekspor tetap jalan lewat URL, hanya tombolnya yang belum tampil. Cadangan: `*.bak-batch-4`. Aman dijalankan ulang.

## Uji manual 5 menit
1. Buka Neraca Saldo, klik **Excel**: buka berkas, pastikan kolom angka bisa dijumlah (pilih sel, lihat Sum di status bar).
2. Klik **PDF** di Buku Besar dengan rentang tanggal bulan berjalan: terbuka di tab baru, ada nomor halaman di kaki.
3. Buka satu Jurnal otomatis dari Faktur yang sudah diposting: baris "Dokumen sumber" menautkan ke faktur.
4. Login sebagai pengguna tanpa hak Umur Piutang, buka `/panel/laporan/ekspor/umur-piutang/pdf`: harus 403.

## Batalkan
Salin balik semua `*.bak-batch-4` ke nama aslinya, lalu hapus baris `require ... 'batch23.php'` di `routes/web/panel.php`.

## Yang diuji di penyusun
- Parser tabel, ekspor Excel (PhpSpreadsheet 1.29, dibaca ulang), dan ekspor PDF (DomPDF 3.1, 1.000 baris) dijalankan sungguhan.
- Installer diuji pada salinan kode Anda (akhir baris LF dan CRLF), dua kali jalan.
- Tes Laravel (`ReportExportWebTest`) belum dijalankan: sandbox tidak punya MySQL.
