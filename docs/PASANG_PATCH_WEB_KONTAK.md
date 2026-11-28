# Patch Web: Pelanggan, Pemasok, dan master Stok

Halaman Blade (daftar + cari + filter + tambah + ubah; hapus untuk master stok):
- /panel/penjualan/pelanggan, /panel/pembelian/pemasok
- /panel/persediaan/{barang,kategori-barang,satuan,merek,gudang}

Memakai CustomerService, SupplierService, dan StockMasterService yang sama dengan API. Tidak ada migrasi baru.

## Pasang
Salin isi zip ke root proyek (menimpa routes/web/panel.php dan app/Support/Web/Navigation.php).
Jika kedua file itu sudah Anda ubah (mis. patch master data), gabungkan manual: blok route dan item menu saja.

## Uji
    php artisan route:list --path=panel
    php artisan view:cache
    php artisan test --filter="ContactMastersWebTest|StockMastersWebTest"

## Belum dijalankan oleh penyusun
Hanya lint PHP dan cek statis (nama rute, komponen, include). Blade belum dikompilasi, tes belum dijalankan.

## Sengaja tidak ada di formulir
Pelanggan/Pemasok: salesperson, akun piutang/utang override. Barang/Kategori: akun override, kode pajak. Gudang: penanggung jawab.
Konversi satuan barang. Nilai-nilai itu dipertahankan saat Ubah (tidak terhapus).
