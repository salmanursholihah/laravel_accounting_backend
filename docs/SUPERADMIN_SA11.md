# SA-11: Integritas & batas berkas

- Cek integritas baru `sisa_tagihan_beli`: faktur pembelian terposting dengan sisa > total, terbayar > total, atau sisa negatif. Hanya jumlah temuan per perusahaan, seperti cek lain. Cek penjualan tidak diubah.
- `QuotaService::assertFileSize` kini dipasang di semua titik unggah tenant yang ada: Rekening Koran (berkas dan teks tempelan) dan impor CSV e-Commerce. API tidak menerima unggahan berkas. Titik unggah baru wajib memanggilnya juga.
- Tes coba ulang job gagal yang berhasil (hilang dari daftar, tercatat di audit, ulang kedua ditolak).
- Tidak ada migrasi. Setelah memasang: `php artisan test` penuh (menyentuh kode tenant).
