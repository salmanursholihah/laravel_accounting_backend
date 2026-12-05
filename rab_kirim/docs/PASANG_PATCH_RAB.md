# Patch B29: Pengajuan Anggaran (RAB) dengan persetujuan Akuntan lalu Owner (final)

Menu baru: **Buku Besar > Pengajuan Anggaran** (`/panel/buku-besar/pengajuan-anggaran`).

## Alur

```
Penyusun (Admin/Akuntan/Owner/role lain yang diberi hak)
   │  Susun RAB (akun laba rugi x bulan x nominal)  ──►  Draft
   │  Ajukan  ──►  nomor RAB/2026/12/00001 diberikan
   ▼
Tahap 1: AKUNTAN   ── Tolak (alasan wajib) ──► Ditolak ──► penyusun ubah lalu "Ajukan ulang" (ronde baru)
   │ Setujui
   ▼
Tahap 2: OWNER (FINAL) ── Tolak ──► Ditolak
   │ Setujui
   ▼
Disetujui ──► di transaksi yang sama RAB ditulis ke menu Anggaran (tabel budgets)
```

Aturan yang dijaga di `BudgetRequestService` (bukan hanya di tampilan):

- Pembuat dan pengaju **tidak boleh** memutuskan RAB-nya sendiri.
- Tahap diputuskan oleh **role** tahap itu (`config/rab.php`). Owner tidak bisa melompati tahap Akuntan selama perusahaan punya Akuntan aktif.
- Tahap **dilewati otomatis** bila (a) role pengaju sama dengan role tahap itu (Akuntan yang mengajukan tidak menyetujui dirinya sendiri; Owner yang mengajukan tidak perlu tahap Owner, tetapi tetap ditinjau Akuntan), atau (b) perusahaan belum punya anggota aktif berperan Akuntan (agar tidak macet). Bisa dimatikan: `'lewati_bila_role_kosong' => false`.
- RAB yang menunggu bisa **ditarik** (jadi draft). RAB ditolak atau draft bisa diubah, lalu diajukan ulang; riwayat tiap ronde tetap tersimpan.
- Penerapan ke `budgets` satu transaksi dengan persetujuan final: gagal menulis = persetujuan batal.
- Baris anggaran dengan kunci sama (nama, tahun, akun, bulan) **diganti** nominalnya; nilai lama disimpan di `budget_request_lines.nominal_sebelumnya`. Baris anggaran lain yang tidak disebut RAB tidak disentuh.
- Semua langkah tercatat di `audit_logs` (entity `budget_request`: create, update, delete, submit, approve, reject, withdraw, apply).

## Berkas

Baru:
- `database/migrations/2026_12_16_000001_b29_budget_requests_rab.php` (3 tabel: `budget_requests`, `budget_request_lines`, `budget_request_approvals`)
- `config/rab.php`
- `app/Models/BudgetRequest.php`, `BudgetRequestLine.php`, `BudgetRequestApproval.php`
- `app/Services/Ledger/Budgets/BudgetRequestService.php`
- `app/Http/Controllers/Web/Ledger/BudgetRequestController.php`
- `routes/web/batch29.php`
- `resources/views/pages/budget-requests/{index,form,show}.blade.php`
- `tests/Feature/Web/BudgetRequestWebTest.php`

Diubah (lihat `rab_b29.diff`, semuanya perubahan kecil):
- `config/rbac.php`: fitur `pengajuan_anggaran` di modul `buku_besar`; Admin diberi level C untuk fitur ini (fitur Buku Besar lain tetap V).
- `config/numbering.php`: jenis `budget_request` (prefix RAB).
- `app/Support/Web/Navigation.php`: label dan menu "Pengajuan Anggaran".
- `routes/web/panel.php`: `require batch29.php`.
- `app/Http/Controllers/Web/Ledger/BudgetMonitorController.php` dan `resources/views/pages/budget-monitor/index.blade.php` (step 3, lihat bawah). Rumus anggaran dan realisasi TIDAK diubah.

## Cara pasang

1. Salin berkas ke project (struktur folder sama), atau `git apply rab_b29.diff` untuk berkas yang diubah.
2. `php artisan migrate` (ada 2 migrasi: `..._000001_b29_...` dan `..._000002_b29b_...`)
3. **`php artisan db:seed --class=RbacSeeder`** (idempoten). Wajib: tanpa ini fitur `pengajuan_anggaran` belum ada di tabel `permissions`, dan semua role selain Owner akan 403. Catatan: seeder menulis ulang hak 6 role bawaan dari `config/rbac.php` (bukan role buatan perusahaan).
4. `php artisan route:clear && php artisan config:clear`
5. `php artisan test --filter=BudgetRequestWebTest`, lalu `--filter=PermissionAuditWebTest`, `--filter=NumberingTest`, `--filter=RbacTest`.

## Hak akses

| Role | Buka daftar | Susun/ubah/ajukan | Memutuskan |
|---|---|---|---|
| Owner | ya | ya | tahap Owner (final) |
| Akuntan | ya | ya | tahap Akuntan |
| Admin | ya | ya (level C) | tidak |
| Kasir, Gudang, Purchasing | tidak | tidak | tidak |

- Role buatan perusahaan (Akses Grup) tidak otomatis mendapat fitur ini: atur di **Pengaturan > Akses Grup** (fitur "pengajuan_anggaran").
- Bila Super Admin pernah meng-override matriks role Admin (SA-8), level C untuk Admin perlu diatur ulang di sana.
- Hak memutuskan tidak lewat RBAC, tetapi nama role di `config/rab.php`. Ubah nama role atau tambah tahap (mis. Kepala Divisi sebelum Akuntan) cukup dengan menambah baris di `steps`; tahap terakhir selalu menjadi persetujuan final.

## Yang BELUM ada (sengaja, agar patch tetap kecil)

- RAB tidak memindahkan nominal antar baris anggaran; untuk itu tetap pakai Transfer Anggaran.
- Logo perusahaan di cetakan (kolom `companies.logo_file_id` ada, tetapi belum ada fitur unggah/baca logo di project).
- Tampilan RAB di Kotak Persetujuan umum (`/panel/persetujuan`); RAB punya daftarnya sendiri karena alurnya dua tahap, sedangkan Kotak Persetujuan lama satu tingkat dan terikat posting jurnal.

## Step 1: Notifikasi email (sudah ada)

- `app/Services/Ledger/Budgets/BudgetRequestMailer.php`, dipanggil controller SESUDAH transaksi service selesai (tidak ada email untuk keputusan yang dibatalkan).
- Saat RAB diajukan atau lolos ke tahap berikutnya: email ke semua anggota aktif ber-role tahap itu (pembuat/pengaju dikecualikan). Tahap final diberi tanda "persetujuan final".
- Saat disetujui final atau ditolak: email ke pembuat dan pengaju (penolakan memuat alasan).
- Memakai `PlatformBulkMail` dan SMTP platform yang sudah ada. Gagal kirim hanya masuk log, alur persetujuan tetap jalan.
- Matikan: `config/rab.php` -> `'notifikasi_email' => false`.
- Email berjalan sinkron (mengikuti `QUEUE_CONNECTION`); bila ingin lewat antrean, set `QUEUE_CONNECTION=database/redis` dan ubah `Mail::send` menjadi `Mail::queue` di mailer.
- Tes: dua tes baru di `BudgetRequestWebTest` (`Mail::fake`).

## Step 2: Lampiran dokumen (sudah ada)

- Tabel `files` (sudah ada di skema, sebelumnya belum dipakai) menyimpan nama asli, path, mime, ukuran, dan SHA-256. Tabel baru `budget_request_attachments` menautkannya ke RAB (migrasi `2026_12_16_000002`).
- Berkas disimpan di disk **privat** (`local` = `storage/app`) pada `company_{id}/rab/{id_rab}/{uuid}.{ext}`; tidak ada URL publik. Unduhan lewat route berhak akses, selalu sebagai attachment dengan `X-Content-Type-Options: nosniff`.
- Batas di `config/rab.php` > `lampiran`: jenis (pdf, jpg, jpeg, png, xlsx, xls, docx, csv), 5 MB per berkas, 10 berkas per RAB, disk.
- Tambah/hapus lampiran: hanya pembuat RAB atau Owner, dan hanya saat draft/ditolak. Begitu diajukan, lampiran terkunci bersama RAB (tarik kembali bila perlu mengubah). Melihat dan mengunduh: semua yang boleh membuka RAB, termasuk penyetuju.
- Menghapus draft ikut menghapus lampiran (baris dan berkas fisik). RAB yang sudah diajukan tidak bisa dihapus sehingga lampirannya tetap sebagai bukti.
- Audit: aksi `attach` dan `detach` pada entity `budget_request`.
- Panduan produksi: pastikan `storage/app` ikut backup; bila memakai S3, ganti `disk` di config (kode memakai `Storage::disk()` sehingga tidak perlu diubah).
- Upload besar butuh `upload_max_filesize` / `post_max_size` PHP dan `client_max_body_size` Nginx minimal 6 MB.

## Step 3: Sisa pagu di Monitor Anggaran (sudah ada)

Monitor Anggaran sebelumnya sudah menghitung selisih (anggaran - realisasi) dan % terpakai; step ini menambah tiga hal tanpa mengubah rumus lama:

1. **Status per akun** (ikon + teks, bukan warna saja). Akun biaya (HPP, beban): *Aman* < 90%, *Hampir habis* 90-100%, *Melebihi* > 100%. Akun pendapatan: *Berjalan*, *Tercapai* bila >= 100%. Anggaran 0 tetapi ada realisasi: *Tanpa anggaran*. Ambang 90% ada di `BudgetMonitorController::status()`.
2. **RAB menunggu / Jika disetujui** (muncul hanya bila ada RAB berstatus menunggu pada filter itu). Efek tiap RAB mengikuti aturan penerapan: baris dengan kunci (nama anggaran, tahun, akun, bulan) yang sudah ada DIGANTI, yang belum ada DITAMBAH; kolom menampilkan selisih terhadap anggaran aktif dan proyeksinya, beserta nomor RAB. Angka Anggaran, Realisasi, dan Sisa tetap angka nyata sampai RAB disetujui final. Akun yang baru muncul dari RAB (belum punya anggaran) ikut tampil dengan anggaran 0. Bila beberapa RAB menyentuh baris yang sama, RAB terbaru yang dihitung (urutan persetujuan belum bisa diketahui).
3. **Halaman RAB untuk penyetuju**: selama belum disetujui, tiap baris menampilkan *Anggaran saat ini* dan *Realisasi bulan itu* sebagai pembanding. RAB yang sudah disetujui punya tombol **Lihat di Monitor Anggaran** (bila pengguna berhak) yang membuka monitor terfilter pada tahun dan nama RAB itu.

Kelas baru `BudgetRequestImpact` hanya membaca data (tidak ada tulis). Tes: 3 tes baru di `BudgetRequestWebTest`; jalankan juga `--filter=BudgetMonitorWebTest` karena view dan controllernya disentuh.

## Step 4: Cetak PDF RAB (sudah ada)

- Tombol **Cetak PDF** (tab baru) dan **Unduh** di halaman detail RAB. URL: `/panel/buku-besar/pengajuan-anggaran/{id}/cetak` (`?unduh=1` = unduh). Hak: fitur `pengajuan_anggaran` aksi `print` (Owner, Akuntan, Admin punya; Kasir/Gudang/Purchasing tidak).
- Memakai DomPDF seperti ekspor laporan (tanpa paket baru). Isi: kop (perusahaan, alamat bila diminta desain), nomor, tahun, total, pembuat/pengaju, **matriks akun x 12 bulan** (atau daftar rincian bila potret), lampiran (nama berkas), jejak persetujuan ronde terbaru, dan kotak tanda tangan.
- **Pita status** di atas dokumen: DRAFT / MENUNGGU PERSETUJUAN / DITOLAK / DISETUJUI FINAL, supaya RAB yang belum final tidak disangka dokumen sah.
- **Tanda tangan otomatis** dari jejak persetujuan: Disusun oleh, lalu tiap tahap (Akuntan, Owner) dengan nama dan tanggal keputusan; tahap dilewati/belum diputuskan ditulis jelas.
- **Mengikuti Desain Cetakan** (Pengaturan > Desain Cetakan, jenis dokumen "Pengajuan Anggaran (RAB)") bila ada desain aktif (yang bertanda default diprioritaskan): teks header, tampilkan alamat, teks footer, label tanda tangan (dipakai apa adanya dengan kolom nama kosong untuk tanda tangan basah), ukuran kertas A4/A5/Letter (lainnya, mis. Thermal 80, jatuh ke A4), dan orientasi. **Lanskap = matriks 12 bulan; potret = daftar rincian.** Tanpa desain: A4 lanskap. Kolom kustom (`kolom`) dan logo tidak dipakai.
- Setiap cetak dicatat di `audit_logs` (aksi `print`).
- Catatan beban: DomPDF memakai memori sebanding jumlah baris; RAB dibatasi secara alami (maks 12 bulan x jumlah akun), jauh di bawah batas 1.000 baris yang diukur untuk laporan.
- Tes: 5 tes baru (header/inline/unduh, hak dan lintas perusahaan, matriks dan tanda tangan otomatis, desain cetakan, tombol). Isi PDF diuji lewat data dan HTML view, bukan dengan membaca biner PDF; periksa tampilan visualnya sekali secara manual.

## Ringkasan seluruh paket B29

| Step | Isi | Migrasi |
|---|---|---|
| 0 | RAB + persetujuan Akuntan lalu Owner (final), terapkan ke Anggaran | `000001` |
| 1 | Notifikasi email | - |
| 2 | Lampiran dokumen | `000002` |
| 3 | Status/pengajuan di Monitor Anggaran, pembanding untuk penyetuju | - |
| 4 | Cetak PDF | - |

Urutan uji disarankan: `--filter=BudgetRequestWebTest`, `BudgetMonitorWebTest`, `PermissionAuditWebTest`, `NumberingTest`, `RbacTest`, lalu seluruh `php artisan test`.
