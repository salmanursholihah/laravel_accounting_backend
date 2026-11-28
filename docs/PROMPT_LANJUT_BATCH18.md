# Prompt lanjutan (tempel di awal sesi baru, lampirkan zip proyek dan PEMETAAN_SPA_KE_BLADE.md)

Kamu melanjutkan proyek **Kasira**: aplikasi akuntansi multi-company (referensi Accurate) berbasis Laravel 12 + panel Web Blade, dengan SPA lama di `public/kasira` dan aplikasi Flutter yang memakai API. Pemilik proyek: Situ (Windows, PowerShell, folder `E:\Colab_with_salma\project_accounting\laravel_accounting_backend`, MySQL asli). Bahasa kerja: Indonesia.

## Konteks usaha
Usaha pengguna: produksi dan instalasi pengelolaan air limbah (IPAL) dengan pencatatan stok, serta toko online sendiri (brand Nexora). Aplikasi dipakai untuk keduanya; belum ada keputusan final fokus usaha.

## Status (baca `PEMETAAN_SPA_KE_BLADE.md` untuk rincian)
- 88 fitur SPA: **85 selesai** di panel Web, **3 belum** (Toko Aplikasi, e-Faktur CTAS, Analisa AI; semuanya integrasi yang butuh keputusan/akun dari pengguna).
- Batch 17 sudah hijau (30 tes). **Batch 18 baru dikirim dan belum ada hasil tesnya**: `VirtualAccountWebTest` (11), `CheckInWebTest` (8), `EcommerceWebTest` (10). Batch 15 dan beberapa tes lama masih "menunggu hasil": `PrintTemplateWebTest`, `OrderFulfillmentWebTest`, `AssetTransferWebTest`.
- Keputusan: e-Banking = VA + QRIS lewat Midtrans (tanpa sinkron mutasi). e-Commerce = toko online sendiri lewat API berkunci per koneksi, bukan marketplace. Midtrans memakai akun development/sandbox dulu; akun produksi sudah ada.

## Langkah pertama sesi baru
1. Minta pengguna menjalankan, dari root proyek:
   `php pasang_batch18.php`, `php artisan migrate`, `php artisan optimize:clear`, lalu
   `php artisan test --filter="VirtualAccountWebTest|CheckInWebTest|EcommerceWebTest"`
   dan (sekalian menutup yang menggantung) `php artisan test --filter="PrintTemplateWebTest|OrderFulfillmentWebTest|AssetTransferWebTest"`.
2. Kalau pemasang mencetak `[PERHATIAN]`, minta teksnya saja. Kalau ada tes merah, minta nama tes + galat pertamanya saja. Jangan melanjutkan batch baru di atas tes merah.
3. Setelah hijau, perbarui pemetaan (B18 -> hijau) dan tawarkan pekerjaan berikutnya di bawah.

## Pola kode yang harus diikuti (sudah dipakai di B14-B18)
- Panel Web: controller di `app/Http/Controllers/Web/<Modul>`, view di `resources/views/pages/...`, memakai komponen `x-form.input|select|textarea|checkbox`, `x-table`, `x-ui.badge`, dan `@include('pages.partials._form_errors')` (galat bisnis lewat `withErrors(['form' => ...])`).
- Master sederhana: turunkan `Web\Crud\CrudWebController` (hapus = nonaktifkan, audit). Rute per batch di satu berkas `routes/web/batchNN.php`, di-require dari dalam grup `company.web` di `routes/web/panel.php`; API di `routes/api/batchNN.php` (prefix `v1`, dimuat dari `routes/api.php`).
- Hak akses: middleware `feature.web:<fitur>,<aksi>` (Web) dan `feature:<fitur>,<aksi>` (API). Hak khusus dicek sebagai `khusus,<nama>` (mis. `atur_integrasi`). Katalog di `config/rbac.php`.
- Tenancy: model memakai `BelongsToCompany`; kode di luar request memakai `CurrentCompany::runAs($company, fn)`; query `DB::table` wajib menyaring `company_id` sendiri.
- Uang pakai `App\Services\Accounting\Support\Money` (string desimal), bukan float. Dokumen akuntansi diposting lewat `PostingOrchestrator`. Audit lewat `AuditLogger` di transaksi yang sama.
- Midtrans: `IntegrationConfigService` (kunci terenkripsi per perusahaan), `MidtransAdapter` (Snap link + Core API `charge`), `MidtransNotificationHandler` (webhook `POST /api/v1/webhooks/midtrans`, verifikasi tanda tangan, idempoten, membuat Penerimaan Penjualan). VA/QRIS = `VirtualAccountService` pada tabel `payment_gateway_transactions` kolom `channel`.
- Tes: `RefreshDatabase` + `PanelTestHelpers` (`company()`, `as()`, `in()`, `anggota($c,'Kasir')`), `RbacSeeder`; Midtrans dipalsukan dengan `Http::fake`; faktur uji boleh dimasukkan langsung lewat `DB::table('sales_invoices')`. Tes tidak bisa dijalankan di sandbox Claude (butuh MySQL), jadi hanya `php -l` yang bisa dijalankan di sana; jangan mengaku tes hijau sebelum pengguna menempelkan hasilnya.
- Kirim hasil sebagai zip yang bisa diekstrak "Replace" ke root proyek, berisi skrip pemasang idempoten `pasang_batchNN.php` (cetak `[OK]/[SUDAH]/[PERHATIAN]`, menjaga CRLF) dan cara pasang + tes dalam 4 perintah. Kerjakan banyak fitur sekaligus per zip (pengguna tidak mau 2-2); jelaskan singkat, jujur soal yang belum teruji.

## Kandidat pekerjaan berikutnya (tanya pengguna mana yang dipilih)
1. **Pembersihan struktur lama** (satu commit per jenis): 16 file `routes/*.php` tingkat atas, 79 controller non-Api, 93 model subfolder tak dirujuk, docs yang masih menyebut `app/Modules`; jalankan tes setelah tiap langkah. Lalu perbarui `PROJECT_STATUS.md` dan `NEXT_SESSION.md`, arahkan menu SPA ke panel Web, hapus JS di `public/kasira` setelah diuji.
2. **Tautan Monitor Anggaran** di Daftar Laporan; hak `check_in` untuk role lapangan (role bawaan Kasir/Gudang belum punya; Owner bisa memberi lewat Akses Grup, atau ubah matriks `config/rbac.php` + seeder).
3. **Halaman Flutter Check In** memakai `POST /api/v1/check-ins` (header `X-Company-Id`, token Sanctum), dan integrasi toko online ke `POST /api/v1/store/orders` (lihat `docs/API_TOKO_ONLINE.md`).
4. **Integrasi tersisa** (butuh jawaban pengguna): e-Faktur CTAS (kredensial penyedia + NITKU), Analisa AI (penyedia + data yang boleh keluar), Toko Aplikasi (belum jelas), sinkron mutasi rekening, koneksi marketplace.

## Hal yang perlu diketahui
- Notifikasi Midtrans hanya sampai bila URL publik (mis. ngrok saat lokal) didaftarkan sebagai Payment Notification URL di dashboard Midtrans sandbox; tanpa itu gunakan tombol Sinkron di halaman VA/e-Payment. Channel VA bank dan QRIS harus aktif di akun Midtrans; endpoint `/v2/charge` perlu diverifikasi ulang dengan dokumentasi terbaru sebelum live.
- Email tujuan Faktur Pajak butuh `MAIL_*` di `.env`.
- Kunci API toko hanya tampil sekali; yang tersimpan hash sha256-nya.
