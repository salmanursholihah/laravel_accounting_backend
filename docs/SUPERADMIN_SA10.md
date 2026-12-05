# SA-10: Tampilan & email

- Halaman 503 pemeliharaan memakai nama, warna, dan logo dari menu Tampilan & logo (logo lewat /platform/logo, yang dikecualikan dari pemeliharaan). Tanpa tabel branding, dipakai bawaan.
- Email massal: kepala email berwarna (rail + garis aksen) dengan nama atau logo. Logo disematkan (cid) hanya saat dikirim sungguhan. Logo WebP tidak tampil di sebagian klien email (mis. Outlook); yang tampil nama sebagai teks. Pakai PNG/JPEG bila penting.
- Log per penerima: tabel platform_bulk_email_recipients (status, alamat tersamar o***@domain, hash berkunci APP_KEY, nama kelas galat). Tanpa isi email, tanpa pesan galat. Lihat dari Komunikasi > email > Rincian.
- Pengiriman lama (sebelum SA-10) tidak punya rincian per penerima.
- Catatan: baris log belum dipangkas otomatis; ukurannya kecil (satu baris per penerima per email massal).
