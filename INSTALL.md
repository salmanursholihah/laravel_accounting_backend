# Landing page dinamis + halaman Daftar

## Cara tercepat (otomatis)
1. Salin seluruh isi zip ke root proyek (timpa bila diminta).
2. Dari root proyek jalankan: `php pasang.php`  (memasang 4 edit di bawah, aman diulang, membuat cadangan `*.bak-landing`).
3. `php artisan migrate && php artisan route:clear && php artisan view:clear`
4. Jalankan tes: `php artisan test --filter=RegisterWebTest`
5. Cek: `php artisan route:list --name=web.register` harus menampilkan `panel/daftar` (GET dan POST).

Bila `pasang.php` melapor GAGAL pada suatu file, pakai edit manual di bawah.

Semua file di folder ini mengikuti struktur proyek. Salin ke root proyek (file `landing.blade.php` dan `Web/LandingController.php` **menimpa** yang lama), lalu lakukan 4 edit kecil di bawah.

## File baru / pengganti
| File | Fungsi |
|---|---|
| `database/migrations/2026_12_23_000001_create_platform_landing_table.php` | tabel `platform_landing` (satu baris per bagian) |
| `app/Services/Platform/Landing/LandingContent.php` | bawaan, skema isian, validasi, simpan (pola sama dengan `PlatformBranding`) |
| `app/Http/Controllers/SuperAdmin/LandingController.php` | CRUD konten di /platform |
| `app/Http/Controllers/Web/LandingController.php` | **menimpa**; kini mengirim konten ke view |
| `resources/views/landing.blade.php` | **menimpa**; landing baru, digerakkan data |
| `resources/views/superadmin/landing/{index,edit}.blade.php` | editor Super Admin |
| `app/Http/Controllers/Web/Auth/RegisterController.php` | halaman & proses daftar |
| `app/Http/Requests/Web/Auth/RegisterRequest.php` | validasi daftar |
| `routes/web/panel/daftar.php` | rute `/panel/daftar` |
| `resources/views/pages/auth/register.blade.php` | form daftar |
| `tests/Feature/Web/RegisterWebTest.php` | tes daftar + landing: `php artisan test --filter=RegisterWebTest` |

## 4 edit pada file yang sudah ada

**1. `routes/web/superadmin.php`** — tambah `use` di atas:
```php
use App\Http\Controllers\SuperAdmin\LandingController;
```
dan tepat setelah blok `// SA-5: tampilan platform` (rute branding):
```php
        // Halaman depan (landing) yang kontennya diatur Super Admin
        Route::get('halaman-depan', [LandingController::class, 'index'])->name('landing.index');
        Route::post('halaman-depan/urutan', [LandingController::class, 'order'])->name('landing.order');
        Route::get('halaman-depan/{kunci}', [LandingController::class, 'edit'])->name('landing.edit');
        Route::put('halaman-depan/{kunci}', [LandingController::class, 'update'])->name('landing.update');
        Route::post('halaman-depan/{kunci}/status', [LandingController::class, 'toggle'])->name('landing.toggle');
        Route::post('halaman-depan/{kunci}/kembalikan', [LandingController::class, 'reset'])->name('landing.reset');
```

**2. `routes/web/panel.php`** — di grup `Route::prefix('panel')`, di bawah `require __DIR__ . '/panel/undangan-langganan.php';`:
```php
    require __DIR__ . '/panel/daftar.php';
```

**3. `resources/views/superadmin/layout.blade.php`** — grup `'Tampilan'`:
```php
'Tampilan' => [['sa.branding.index', 'sa.branding.*', 'Tampilan & logo'], ['sa.landing.index', 'sa.landing.*', 'Halaman depan']],
```

**4. `resources/views/pages/auth/login.blade.php`** — di bawah tautan "Lupa kata sandi?":
```blade
@if (\App\Services\Platform\Landing\LandingContent::registrationOpen())
<p class="hint" style="text-align:center">Belum punya akun? <a href="{{ route('web.register') }}">Daftar</a></p>
@endif
```

## Jalankan
```
php artisan migrate
php artisan route:clear && php artisan view:clear
```
(Pastikan `RbacSeeder` sudah pernah dijalankan: pendaftar menjadi Owner lewat role sistem "Owner".)

## Cara pakai
- Super Admin: **/platform → Tampilan → Halaman depan**. Ubah teks, urutan, aktif/nonaktif per bagian; tombol "Lihat halaman depan" membuka pratinjau (`/?pratinjau=1`).
- Harga di landing otomatis dari **Paket & langganan** (paket aktif).
- Tutup/buka pendaftaran: Halaman depan → Pengaturan umum → "Pendaftaran … dibuka".
