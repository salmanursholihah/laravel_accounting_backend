# Struktur route

Semua rute HTTP ada di dua file, seperti bawaan Laravel:

    routes/
      web.php        landing "/", redirect, panel /panel/* (sesi), Super Admin /platform/*
      api.php        API /api/v1/* (prefix "api" dan middleware "api" dari RouteServiceProvider)
      console.php    perintah artisan
      channels.php   broadcast

Di dalam file, penanda `▼ MULAI ... ▲ SELESAI` menunjukkan asal tiap potongan (peninggalan struktur modular lama).
URUTAN rute penting untuk pencocokan: rute dengan parameter ({id}, {token}) harus di bawah rute yang spesifik.

Setelah mengubah: php artisan route:clear (dan route:cache di production, bila dipakai).
Closure tidak boleh dipakai di file rute karena route:cache akan gagal.
