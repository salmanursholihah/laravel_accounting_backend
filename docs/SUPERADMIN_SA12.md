# SA-12: Ekspor dan pemulihan per perusahaan

Keputusan (usul yang disetujui): ekspor hanya sebagai berkas di server tanpa tombol unduh; pemulihan hanya lewat artisan oleh operator; semuanya tercatat di audit.

- Menu: /platform/ekspor-perusahaan (juga tautan di Backup & data). Alasan wajib. Dikerjakan di antrean (queue:work harus jalan).
- Berkas: storage/app/platform-exports (ubah dengan PLATFORM_EXPORT_DIR), format NDJSON+gzip, izin 0600, berisi baris perusahaan itu dari semua tabel ber-company_id, ditambah role_permissions milik role perusahaan. Dibaca dalam satu transaksi (snapshot konsisten), jumlah baris dicocokkan, checksum SHA-256 dicatat.
- Berkas MENGANDUNG data keuangan tenant. Jaga folder tetap privat (di luar public/), dan jangan ikut ke repositori. Dihapus otomatis setelah PLATFORM_EXPORT_KEEP_DAYS (bawaan 14) oleh `platform:export-prune` (harian 03:45); riwayat tetap dengan status "dihapus".
- Pemulihan: `php artisan platform:company-restore NAMA_BERKAS` (hanya memeriksa) lalu `php artisan platform:company-restore NAMA_BERKAS --jalankan --alasan="..."`.
  Syarat: berkas tercatat selesai dan checksum cocok; versi migrasi sama; perusahaan (id dan public_id) TIDAK ADA sama sekali di database dan tidak ada baris tenant-nya; pengguna dan role yang dirujuk anggota sudah ada. Satu transaksi: gagal berarti tidak ada yang berubah. Tidak menimpa dan tidak menggabung.
  Karena itu pemulihan dipakai untuk database pemulihan atau perusahaan yang sudah terhapus. Untuk membatalkan kesalahan data di perusahaan yang masih ada, pakai backup database.
- Batas yang perlu diketahui: tabel tenant dikenali dari kolom company_id (ditambah role_permissions). Tabel tenant baru tanpa kolom company_id harus didaftarkan di CompanyExporter::EXTRA. Kolom biner tidak didukung (ekspor gagal dengan pesan JsonException, tidak merusak apa pun). File unggahan di disk tidak ikut (aplikasi tidak menyimpan berkas tenant).
- Pengguna (akun login) tidak ikut diekspor: akunnya global dan bisa menjadi anggota perusahaan lain.
