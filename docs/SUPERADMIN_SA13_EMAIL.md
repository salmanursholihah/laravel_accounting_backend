# SA-13 (bagian email): undangan pengguna dan reset sandi

- Templat baru `undangan_pengguna` dan `reset_sandi` (Komunikasi > templat). Cadangan: config/comms.php.
- Undangan: `CompanyUserService::invite` mengirim email berisi tautan `/panel/undangan/{token}`. Gagal kirim tidak membatalkan undangan; tautan dan token tetap tampil sekali di halaman Pengguna.
- Reset sandi: tetap notifikasi `ResetPassword`, tetapi isinya dari templat (`ResetPassword::toMailUsing`).
- Halaman terima undangan `/panel/undangan/{token}`: wajib login, email akun harus sama dengan email undangan, memakai `CompanyUserService::accept`.
- Kepala email: nama, warna, logo platform (SA-10). Kalimat kaki bisa diganti lewat parameter `$footer` pada `PlatformBulkMail`.
- Batas: undangan untuk email yang belum punya akun harus daftar dulu (di aplikasi Kasira) dengan email yang sama, baru membuka tautan.
