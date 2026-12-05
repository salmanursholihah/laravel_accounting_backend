# SA-5 Tampilan platform (Menu 13: /platform/branding)
- Tabel platform_branding (satu baris id=1): app_nama, warna_utama, warna_aksen, warna_rail, logo (base64 di database, tanpa storage:link).
- Kelas: App\Services\Platform\Branding\PlatformBranding (get/css/logo/kontras), App\Services\SuperAdmin\BrandingAdminService, SuperAdmin\BrandingController.
- Route: sa.branding.{index,update,reset} (platform.admin) dan sa.brand.logo (publik: GET /platform/logo, dipakai halaman login).
- Aksi audit: branding.update, branding.reset (hanya kolom berubah; logo = "diganti (n byte)" / "dihapus").
- Aturan: warna #RRGGBB; warna utama dan menu samping harus kontras >= 4,5:1 terhadap putih; logo PNG/JPEG/WebP <= 512 KB, <= 2000x2000 px, SVG ditolak.
- Mode gelap tetap memakai palet gelap bawaan; warna kustom berlaku di mode terang.
- Berkas lama yang ditimpa: layouts/guest, layouts/app, layouts/partials/sidebar, superadmin/layout (blade), routes/superadmin.php.
- Belum: tampilan per perusahaan (white-label), halaman pemeliharaan 503 masih bertuliskan Kasira, email massal belum memakai logo.
