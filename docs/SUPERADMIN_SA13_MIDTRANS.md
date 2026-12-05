# SA-13 bagian langganan: pilih paket dan bayar lewat Midtrans platform

## Alur
1. Super Admin mengisi Server Key, Client Key, mode (sandbox/live), dan status aktif di **Integrasi > Midtrans platform**.
2. Owner perusahaan membuka **Pengaturan > Langganan** (`/panel/langganan`), memilih paket, lalu diarahkan ke halaman bayar Midtrans (Snap).
3. Midtrans mengirim notifikasi ke `POST /api/v1/webhooks/midtrans-platform`. Jika lunas, langganan aktif otomatis dan tercatat di audit (`subscription.paid`).
4. Tanpa webhook (tes lokal): tombol **Cek status** di halaman Langganan membaca status langsung dari API Midtrans.

## Aturan
- Paket yang bisa dibeli: aktif dan `harga_bulanan` > 0. Satu pembayaran = satu masa aktif (`masa_aktif_hari`, 30 hari bila kosong) seharga `harga_bulanan`.
- Paket yang sama: masa aktif ditambah dari tanggal berakhir (atau hari ini bila sudah kedaluwarsa). Paket lebih tinggi: mulai hari ini. Penurunan paket hanya oleh Super Admin.
- Gagal, kedaluwarsa, batal: hanya status tagihan yang berubah. Langganan tidak berubah.
- Notifikasi ganda tidak memperpanjang dua kali. Tanda tangan dan jumlah diverifikasi sebelum apa pun diproses.
- Hanya Owner yang membayar. Semua anggota boleh melihat paket dan tagihan.
- Pembayaran lunas untuk perusahaan yang sudah ditutup: tagihan ditandai lunas, langganan tidak berubah, ada catatan dan audit `subscription.paid_not_applied` untuk ditangani manual.

## Batas
- Refund dan chargeback dari Midtrans diabaikan (langganan tidak dicabut otomatis).
- Setelah bayar, pengguna tidak otomatis kembali ke panel kecuali Finish URL diatur di dashboard Midtrans; gunakan tombol Cek status.
- Webhook hanya bisa diuji dari Midtrans dengan URL publik (ngrok). Daftarkan URL itu di Settings > Configuration > Payment Notification URL pada akun Midtrans milik platform.
