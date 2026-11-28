# Pasang batch master 2 (belum dijalankan)

Isi: Aset Tetap, Kategori Aset, Komisi Penjual, Target Penjualan, Transaksi Berulang, Penomoran, Pengguna.

1. Salin isi zip ke root proyek. `routes/web/panel.php` dan `app/Support/Web/Navigation.php` ditimpa
   (keduanya dibuat dari versi terakhir yang ada di 1.zip/2.zip, ditambah entri batch ini). Gabungkan manual bila Anda mengubahnya.
2. `php artisan route:list --path=panel` untuk memastikan rute baru terdaftar.
3. `php artisan test --filter="AssetCategoryWebTest|FixedAssetWebTest|CommissionRuleWebTest|SalesTargetWebTest|RecurringWebTest|NumberingWebTest|CompanyUserWebTest"`
4. Bila ada yang merah, kirim 40 baris terakhir `storage\logs\laravel.log` beserta nama tesnya.

Catatan desain:
- Aset Tetap, Kategori Aset, Transaksi Berulang, Penomoran, Pengguna memanggil service yang sama dengan API.
- Komisi dan Target belum punya service (logikanya ada di Api\Sales\B9MasterController). Web memakai aturan validasi dan audit yang sama; hapus = nonaktifkan.
- Transaksi Berulang: isi template diketik sebagai JSON sampai komponen baris dinamis ada. Menjalankan jadwal (runDue) tidak dari halaman ini.
- Pengguna: token undangan hanya tampil sekali setelah undangan dibuat (sama dengan API); penerimaan undangan tetap lewat API.
- Belum dites: hak akses per peran selain pemeriksaan 403 untuk role Gudang, dan penguncian aset yang sudah berjadwal penyusutan.
