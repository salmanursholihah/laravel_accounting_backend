# Struktur route

Semua rute HTTP hanya ada di dua folder. `console.php` (perintah artisan) dan `channels.php` (broadcast) bukan rute HTTP dan tetap di sini.

    routes/
      api/index.php          pintu masuk API (dimuat RouteServiceProvider, awalan /api); memuat berkas modul di folder ini
      api/<modul>.php        satu berkas per modul; URUTAN require di index.php PENTING
      web/index.php          pintu masuk web (landing "/", redirect, memuat panel.php)
      web/panel.php          panel /panel/* (sesi); memuat potongan di web/panel/
      web/panel/<topik>.php  potongan panel, di-require dari dalam grup middleware panel.php (urutan penting)
      web/superadmin.php     Super Admin /platform/*

Menambah rute: taruh di berkas modul yang sesuai, atau buat berkas baru lalu tambahkan satu baris `require` di index.php / panel.php pada posisi yang tepat.
Setelah mengubah: php artisan route:clear
