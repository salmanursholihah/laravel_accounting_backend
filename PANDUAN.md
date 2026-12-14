# Gabung routes Nara menjadi web.php + api.php

Isi paket ini
- routes/web.php, routes/api.php : hasil gabungan siap pakai (dari routes.zip yang Anda kirim)
- routes/README.md               : pengganti README lama
- tools/gabung_route.php         : pembuat ulang web.php/api.php dari struktur lama (kalau repo Anda sudah berubah dari zip)
- tools/cek_setara.php           : pembanding lama vs baru, tanpa DB dan tanpa aplikasi jalan

Hasil uji di sisi saya: API 380 rute dan Web 548 rute, identik (URI, nama, middleware, where, aksi, urutan).
Ada 6 nama kelas yang bentrok antar namespace (Dashboard, Subscription, Security); sudah diberi alias otomatis.
Tetap jalankan route:list di aplikasi Anda (langkah 5) karena itu pembuktian yang sebenarnya.

## Langkah (PowerShell, di root proyek Laravel)

1. Pastikan test pembayaran dan pendaftaran sudah lewat, dan git bersih.
   git status
   git checkout -b refactor/route-gabungan

2. Foto kondisi SEBELUM (jangan ubah apa pun dulu).
   php artisan route:clear
   php artisan route:list --json > rute_sebelum.json

3. Cek siapa yang memuat routes/integration.php (file di luar folder api).
   Select-String -Path app\*,bootstrap\*,config\* -Pattern "integration.php" -Recurse
   - Tidak ada hasil: file itu peninggalan, biarkan saja, jangan disentuh di branch ini.
   - Ada hasil: kirim hasilnya ke saya sebelum lanjut (bisa jadi webhook terdaftar ganda).

4. Pasang hasil gabungan.
   a. Salin routes\web.php, routes\api.php, routes\README.md dan folder tools\ dari paket ini ke proyek.
      (Kalau repo Anda sudah beda dari zip, buat ulang: php tools/gabung_route.php routes routes)
   b. Cek setara tanpa aplikasi:
      php tools/cek_setara.php routes routes
      Harus mencetak SAMA untuk API dan WEB.
   c. Ubah app\Providers\RouteServiceProvider.php, hanya isi $this->routes(function () { ... }):
        Route::middleware('api')->prefix('api')->group(base_path('routes/api.php'));
        Route::middleware('web')->group(base_path('routes/web.php'));
      Jangan hapus configureRateLimiting (limiter 'login' dipakai oleh rute login).
      Dulu superadmin.php dimuat terpisah; sekarang ikut di web.php. Kalau di provider Anda baris superadmin
      memakai middleware/prefix berbeda dari 'web', kirim isi provider ke saya sebelum lanjut.
      Catatan: kalau memakai Laravel 11/12 tanpa RouteServiceProvider, ubah withRouting() di bootstrap/app.php.

5. Foto SESUDAH lalu bandingkan.
   php artisan route:clear
   php artisan route:list --json > rute_sesudah.json
   git diff --no-index --stat rute_sebelum.json rute_sesudah.json
   Harapan: tidak ada perbedaan. Lalu:
   php artisan route:cache
   php artisan route:clear
   php artisan test
   Hasil test harus sama dengan sebelumnya (hanya 2 kegagalan Midtrans lama).

6. Buka halaman utama secara manual: /panel/masuk, /panel/daftar, tautan verifikasi email, /platform/masuk.

7. Baru setelah semua cocok, hapus struktur lama (di branch yang sama, commit terpisah supaya mudah dibatalkan).
   git rm -r routes/web routes/api
   (routes/integration.php TIDAK dihapus, lihat langkah 3)
   git add routes tools
   git commit -m "refactor: gabung routes modular menjadi web.php dan api.php"

8. Deploy sendiri, bukan bersamaan dengan perubahan lain.
   Di server: git pull, php artisan route:clear, php artisan route:cache (kalau sebelumnya dipakai),
   sudo systemctl reload php8.x-fpm.
   Cek: webhook https://nara.ptutamacta.com/api/v1/webhooks/midtrans-platform dari tombol uji di dashboard Midtrans
   harus tetap 200.

## Batalkan
Sebelum langkah 7: git checkout . dan git clean -fd routes tools (atau pindah ke branch utama).
Setelah deploy: git revert <commit>, lalu route:clear dan reload PHP-FPM.

## Catatan temuan
- web/panel.php versi lama diawali BOM (3 byte tak terlihat) yang ikut tercetak setiap rute dimuat.
  Di hasil gabungan BOM sudah hilang; tidak mengubah rute.
- File cadangan *.bak-daftar dan *.bak-bayar tidak ikut digabung (memang tidak pernah dimuat).
