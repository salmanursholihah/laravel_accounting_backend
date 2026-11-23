# Antarmuka Kasira di dalam backend Laravel

Prototipe HTML dipindahkan ke backend ini secara bertahap. Tidak ada build tool (tidak ada Vite/npm):
aset statis di `public/kasira/`, satu halaman Blade di `resources/views/kasira/app.blade.php`.

## Cara menjalankan (lokal)
1. `.env`: MySQL 8.0.16+ (SQLite/MariaDB tidak didukung migrasi), `APP_URL=http://127.0.0.1:8000`.
   `SANCTUM_STATEFUL_DOMAINS` harus memuat host:port yang dipakai membuka halaman (default sudah memuat `localhost` dan `127.0.0.1:8000`).
2. `php artisan migrate && php artisan db:seed --class=DemoSeeder`
3. `php artisan serve`, buka `http://127.0.0.1:8000/app`, masuk `budi@contoh.id` / `rahasia123`.

## Struktur
| File | Isi |
|---|---|
| `public/kasira/css/kasira.css` | Seluruh CSS prototipe (sudah termasuk gaya layar yang belum dipindahkan) |
| `public/kasira/js/features.js` | Katalog 11 modul dan 88 fitur (apa adanya dari prototipe) |
| `public/kasira/js/api.js` | Klien API: cookie sesi + CSRF + header `X-Company-Id`, galat 401/419/422 |
| `public/kasira/js/core.js` | Pembantu global yang namanya sama dengan prototipe (`$`, `rp`, `pg`, `toast`, `dlg`, `head`, ...) |
| `public/kasira/js/dashboard.js` | Beranda dari `GET /api/v1/dashboard` (KPI, grafik 12 bulan, perlu perhatian, umur piutang/utang, stok menipis) |
| `public/kasira/js/screens/master.js` | Mesin master generik (tabel, cari, filter status, panel samping, simpan, aktif/nonaktif, hapus) + konfigurasi 9 master (Pelanggan, Pemasok, Syarat Pembayaran, Barang & Jasa, Satuan, Merek, Gudang, Akun Perkiraan, Pajak) |
| `public/kasira/js/screens/invoice.js` | Mesin dokumen: Faktur Penjualan dan Faktur Pembelian (daftar, form, simpan draft, posting, void, hapus draft) |
| `public/kasira/js/screens/payment.js` | Mesin dokumen beralokasi (pola A): Pembayaran Pembelian (daftar, form, faktur terbuka, alokasi otomatis/manual, simpan draft, posting, void, hapus draft) |
| `public/kasira/js/screens/cash.js` | Mesin dokumen Kas & Bank: Penerimaan, Pembayaran, Pencatatan Beban (header + baris akun, pajak dihitung server) dan Transfer Bank (header saja). Daftar, form, simpan draft, posting, void, hapus draft |
| `public/kasira/js/screens/journal.js` | Jurnal Umum: daftar (filter tipe/tanggal/nomor), detail, jurnal baru langsung posting (tanpa draft), void untuk jurnal umum/koreksi |
| `public/kasira/js/screens/adjust.js` | Penyesuaian Persediaan: daftar (filter status), form barang + qty selisih, simpan draft, posting, void, hapus draft |
| `public/kasira/js/screens/report.js` | Laporan (pola R, hanya baca). **Daftar Laporan** = pintu tunggal (daftar di kiri, isi di kanan, seperti prototipe) untuk Neraca, Laba Rugi, Neraca Saldo, Buku Besar (izin `laporan_keuangan`), Umur Piutang (`umur_piutang`), Umur Utang (`umur_utang`). **Histori Akun** = fitur sendiri (modul Buku Besar). Angka akun pada laporan bisa diklik untuk menelusuri ke Histori Akun. Ekspor CSV (hak `export`) dan Cetak (hak `print`) |
| `public/kasira/js/screens/stock.js` | Laporan persediaan (pola R, hanya baca): **Barang per Gudang** (fitur sendiri di modul Gudang; filter gudang, cari barang, hanya yang ada stok, Muat lainnya) dan **Kartu Stok** (laporan di Daftar Laporan; pilih barang + gudang + rentang tanggal, saldo berjalan). Dimuat setelah report.js |
| `public/kasira/js/screens/closing.js` | Proses Akhir Bulan (pola W, wizard 4 langkah: Periksa, Proses otomatis, Tinjau, Kunci periode) dan Tutup Tahun Buku (periode ke-12), plus Buka kunci. Dimuat setelah stock.js |
| `public/kasira/js/screens/bank.js` | Rekening Koran: daftar, lihat, hapus, dan wizard impor CSV (Pilih berkas, Petakan kolom, Tinjau, Simpan). Dimuat setelah closing.js |
| `public/kasira/js/screens/reconcile.js` | Rekonsiliasi Bank (pola W): daftar sesi, mulai dari rekening koran, ruang kerja (cocokkan otomatis/manual, buat transaksi dari baris koran, selesai, buka kembali, hapus sesi). Dimuat setelah bank.js |
| `public/kasira/js/screens/approval.js` | Kotak Persetujuan (`#/persetujuan`): tiga tab (Menunggu saya, Diajukan saya, Riwayat), setujui, tolak (alasan wajib), tarik kembali, angka lonceng. Dimuat setelah reconcile.js |
| `public/kasira/js/screens/rules.js` | Aturan Persetujuan (`#/aturan_persetujuan`): daftar, tambah, ubah, nonaktifkan/aktifkan aturan. Dimuat setelah approval.js |
| `public/kasira/js/screens/assets.js` | Kategori Aset (mesin master) dan Aset Tetap (layar khusus: daftar, tambah, ubah, hapus, jadwal penyusutan). Dimuat setelah rules.js |
| `public/kasira/js/shell.js` | Rail, flyout, pencarian, masuk, pilih/buat perusahaan, menu menurut izin, router layar |

## Cara menambah layar (langkah berikutnya)
Buat berkas baru `public/kasira/js/screens/<nama>.js`, muat setelah `shell.js` di Blade, lalu daftarkan:
- `SCREENS["faktur_penjualan"] = (f, m, j) => { ... }` untuk layar satu fitur, atau
- `PATTERN["M"] = (f, m, j) => { ... }` untuk satu pola yang dipakai banyak fitur (D, A, M, R, W, S, G, I).
Kunci `SCREENS` adalah slug izin backend (`f.slug`). Menu, hak akses, dan penolakan akses sudah ditangani shell.
Data selalu lewat `API.get/post/put/del` (balasan `{ data: ... }`), jangan pakai data contoh prototipe.

## Laporan (langkah 4e)
- Umur Piutang, Umur Utang, dan Laporan Keuangan **bukan** menu sendiri di katalog prototipe (`features.js`); semuanya dibuka dari
  Daftar Laporan. Karena itu alamat `#/umur_piutang` atau `#/laporan_keuangan` tidak ada. Izinnya tetap per fitur backend:
  Kasir melihat Umur Piutang, Purchasing Umur Utang, Owner/Admin/Akuntan semua laporan keuangan (sejak 4f, Kartu Stok juga tampil untuk setiap peran yang punya izin `barang_per_gudang` dan `daftar_laporan`, lihat bagian 4f).
- Pemilih periode (Neraca, Laba Rugi, Neraca Saldo) memakai `GET /fiscal-years` yang butuh hak `proses_akhir_bulan:view`.
  Peran khusus yang punya `laporan_keuangan` tetapi tidak punya hak itu akan melihat pesan "Daftar periode tidak dapat dimuat".
  Buku Besar dan Histori Akun memakai rentang tanggal sehingga tidak terpengaruh.
- Penelusuran akun hanya aktif di mode Rinci (mode Ringkas menggabungkan akun ke induknya, yang tidak punya mutasi sendiri).
  Histori Akun butuh hak lihat Akun Perkiraan untuk memilih akun sendiri; tanpa itu, akun hanya datang dari penelusuran.
- Angka ditampilkan dalam rupiah penuh (pembulatan tampilan); tanda kurung = negatif. CSV memakai titik koma + BOM (untuk Excel
  berlokal Indonesia), angka bulat tanpa pemisah ribuan, dan teks berawalan `=`, `+`, `@` diberi tanda `'`.
- Umur Piutang/Utang belum mengurangkan retur dan uang muka (modulnya belum ada di backend; layar menampilkan catatan itu).
- Belum ada: Arus Kas, Penjualan/Pembelian, SPT PPN; penelusuran dari Histori Akun ke dokumen sumber.

## Persediaan (langkah 4f)
- **Barang per Gudang** (`#/barang_per_gudang`) dan **Kartu Stok** memakai satu izin backend: `barang_per_gudang`. Kartu Stok bukan menu sendiri; ia dibuka dari
  Daftar Laporan (grup "Persediaan", bersama tautan ke Barang per Gudang). Klik baris Barang per Gudang menelusuri ke Kartu Stok barang + gudang itu
  (rentang awal tahun sampai hari ini), dengan tombol "Kembali ke Barang per Gudang". Penelusuran hanya aktif bila peran juga punya `daftar_laporan`.
- **Respons tanpa pembungkus `data`**: `reports/stock-by-warehouse` membalas `{ rows, next }` dan `reports/stock-card` membalas
  `{ saldo_awal, rows, next_after_id, perlu_hitung_ulang }` langsung, tidak dibungkus `{ data }` seperti endpoint lain. `kBody()` di stock.js menerima kedua bentuk.
- **HPP dan nilai** hanya dikirim server untuk pemegang hak khusus `lihat_hpp` (menurut `config/rbac.php`: Owner, Admin, Akuntan, Gudang, Purchasing; **tidak** Kasir).
  Tanpa hak itu kolom HPP/Nilai/Harga satuan disembunyikan dan layar menampilkan catatan. Layar mendeteksinya dari ada tidaknya kunci `nilai_saldo` / `saldo_awal.nilai`.
- Jumlah barang boleh pecahan (sampai 4 desimal, `kQty`); HPP dan harga satuan 2 desimal (`kUnit`); nilai rupiah dibulatkan seperti laporan lain.
- Paginasi keyset: Barang per Gudang memakai `after_item_id` + `after_warehouse_id`, Kartu Stok memakai `after_id`. Total masuk/keluar/saldo akhir Kartu Stok baru
  ditampilkan setelah semua halaman termuat (sebelum itu "…"), karena dihitung dari baris yang sudah dimuat. **Ekspor CSV mengambil semua halaman** (bukan hanya yang tampil).
- Pemilih barang/gudang di Kartu Stok memakai `GET /items?tipe=barang` (hak Barang & Jasa) dan `GET /warehouses` (hak Gudang); daftar barang dibatasi 50 dan
  dicari lewat kolom "Cari barang". Tanpa hak itu, pilihan nonaktif dan barang/gudang hanya datang dari penelusuran Barang per Gudang.
- Batasan yang diketahui: server belum mengirim **nomor dokumen** sumber; Kartu Stok menampilkan jenis + id (mis. "Faktur Penjualan #3"). Jenis yang belum punya label
  tampil sebagai nilai `source_type` mentah. Pemindahan antar-gudang, retur, dan penerimaan barang belum ada di backend, jadi belum muncul di kartu.

## Proses Akhir Bulan (langkah 4g)
- `#/proses_akhir_bulan` (modul Perusahaan, izin `proses_akhir_bulan`). Pilih periode (default = periode terbuka paling awal, karena penutupan harus berurutan), lalu empat langkah:
  1. **Periksa**: `GET /periods/{id}/close-check` + `close-logs`. Item berstatus Lolos / Peringatan / Gagal / Belum tersedia (modul belum ada di backend).
  2. **Proses otomatis**: hanya tampil bila item bersangkutan gagal. *Hitung ulang HPP* memanggil `GET /stock/recalc/pending` lalu `POST /stock/recalc` satu barang+gudang per panggilan
     (butuh hak khusus `jurnal_koreksi`; endpoint tidak punya mode "semua", jadi layar yang mengulang). *Penyusutan aset* memakai `depreciation-preview` (butuh `aset_tetap:view`) dan
     `POST /periods/{id}/depreciation` (hak khusus `tutup_periode`). Setelah tiap proses, checklist diperiksa ulang. Item lain (draft, neraca saldo, saldo ringkas, urutan) hanya bisa diperbaiki manual.
  3. **Tinjau**: selalu memeriksa ulang dari server. Peringatan butuh centang konfirmasi; gagal memblokir.
  4. **Kunci periode**: `POST /periods/{id}/close` dengan `{ konfirmasi }`. Bila server menolak (409 `confirm_required` atau 422 `close_blocked`), checklist terbaru dari `hasil` ditampilkan di langkah Tinjau.
- **Periode ke-12** ditolak oleh `POST /periods/{id}/close`; layar otomatis memakai alur **Tutup Tahun Buku**: `GET /fiscal-years/{id}/close-preview` (checklist + ringkasan jurnal penutup: jumlah akun,
  laba/rugi bersih) dan `POST /fiscal-years/{id}/close`. Hasilnya menampilkan nomor jurnal penutup dan apakah tahun buku berikutnya dibuat otomatis.
- **Buka kunci** (hak khusus `buka_kunci_periode`, Owner): `POST /periods/{id}/reopen` atau, untuk tahun yang sudah ditutup, `POST /fiscal-years/{id}/reopen`; alasan wajib. Periode 1 sampai 11 tahun yang dibuka kembali tetap terkunci.
  Backend menolak membuka satu periode bila tahun bukunya masih Closed (pesan server ditampilkan apa adanya).
- **Hak khusus** dibaca dari `/company/permissions` sebagai fitur `khusus` (`can("khusus", "tutup_periode")`). Tanpa hak itu, tombol Kunci periode dan proses otomatis nonaktif/disembunyikan dengan catatan.
- Riwayat penutupan memakai `close-logs` (20 terbaru). Hanya penolakan dan penutupan berbasis checklist yang dicatat server.
- Belum ada: Rekonsiliasi Bank (pola W lain), Rekening Koran; layar ini juga belum menautkan item gagal ke dokumennya (mis. daftar draft).
- Rincian `detail` item checklist hanya diterjemahkan untuk kunci yang dikenal (`per_jenis`, `periode_terbuka`, `rekening_koran`, `jumlah`); kunci baru dari backend diabaikan sampai ditambahkan di `clsDetail()`.

## Rekening Koran (langkah 4h)
- `#/rekening_koran` (modul Kas & Bank, izin `rekening_koran`: view / create / delete). Daftar rekening koran terbaru dulu (`GET /bank-statements`, halaman 50 dengan `before_id`), status rekonsiliasi per baris, Lihat (baris mutasi), Hapus.
  Hapus disembunyikan bila rekening koran sudah dipakai sesi rekonsiliasi; server juga menolaknya (409 `statement_in_use`).
- **Wizard impor** (hanya pemegang hak create):
  1. *Pilih berkas*: rekening bank (hanya bank aktif; kas tidak punya rekening koran) dan berkas CSV (UTF-8, maks 2 MB / 2.000 baris). OFX dan MT940 belum didukung.
  2. *Petakan kolom*: kolom tanggal, deskripsi, dan nilai (dua kolom debit/kredit, atau satu kolom jumlah dengan negatif = uang keluar, opsional dibalik); format tanggal dan angka; lewati baris awal/akhir (judul, baris total).
     Pemetaan ditebak dari baris judul. Baris bermasalah dilaporkan dengan nomor baris dan memblokir Lanjut.
  3. *Tinjau*: periode (disarankan awal dan akhir bulan), saldo awal dan akhir. Rumus "saldo awal + kredit - debit = saldo akhir" dicek langsung; tanggal di luar periode memblokir.
  4. *Simpan*: `POST /bank-statements` dengan `sumber: "impor"`. Angka dikirim sebagai string desimal 4 digit.
- Berkas dibaca dan dipetakan di peramban (tanpa endpoint impor di server): pengurai CSV, tanggal, dan angka ada di bagian atas `bank.js` (`bkCsv`, `bkTgl`, `bkAng`, `bkBuild`) dan dihitung dengan BigInt berskala 4 desimal.
  `bkAng` menolak pengelompokan ribuan yang salah ("1.5" pada format Indonesia ditolak, bukan dibaca 15) supaya salah pilih format langsung ketahuan.
- Backend yang ditambahkan di langkah ini (sebelumnya route dan service merujuk ke kelas yang tidak ada): model `BankStatement` dan `BankStatementLine`, `Statements/BankStatementService`,
  `BankStatementController` (index, store, show, destroy), pemuatan `Reconciliation/routes.php` di `CashBankServiceProvider` (sebelumnya tidak dimuat sama sekali), dan `rekening_koran` di daftar baca `BankAccountController`.
  Route `POST bank-statements/import` dihapus (impor dilakukan di layar). **Kode PHP ini belum pernah dijalankan** (tidak ada PHP di lingkungan pembuatnya); jalankan `php artisan test --filter=BankStatementTest`.
- Belum ada: input manual rekening koran, impor OFX/MT940, Histori Bank.

## Penerimaan Penjualan (langkah 4j)

`#/penerimaan_penjualan` (menu Penjualan). Backend baru di `app/Modules/Sales/Receipts/` (service, posting handler), `SalesReceiptController`, dua model, route `sales-receipts` dan tes `tests/Feature/Sales/SalesReceiptTest.php`. API cermin Pembayaran Pembelian (`rekening_id` = rekening yang menerima uang, disimpan di kolom `rekening_penerimaan_id`).

- Alokasi otomatis: `allocations` kosong, server menghitung saat Posting (jatuh tempo terlama dulu, ALG-06). Manual: jumlah alokasi harus sama dengan nominal dan tiap baris tidak melebihi sisa faktur.
- Posting: Dr Kas/Bank, Cr Piutang Usaha (subledger pelanggan; akun override pelanggan dipakai bila ada). Sisa tagihan dan `status_pembayaran` faktur diperbarui di transaksi yang sama; gagal alokasi membatalkan seluruh posting.
- Void: jurnal pembalik, sisa tagihan faktur pulih. Faktur yang punya penerimaan aktif tidak bisa di-void sebelum penerimaannya di-void (sudah ada di handler faktur). Penerimaan yang sudah dicocokkan di rekonsiliasi bank tidak bisa di-void.
- Belum ada: kelebihan terima sebagai uang muka penjualan, diskon pelunasan cepat. `jatuh_tempo` faktur boleh NULL; dianggap sama dengan tanggal faktur.
- Perubahan kecil lain: `BankAccountController` kini mengizinkan hak `penerimaan_penjualan` membaca daftar rekening; `DashboardService` menghitung draft `sales_receipts`.
- PHP belum pernah dijalankan (tanpa vendor/MySQL); hanya `php -l`. Layar diuji lewat `tests/js/penerimaan.e2e.cjs`.

## Kotak Persetujuan (langkah 4k)

`#/persetujuan`, dibuka dari **lonceng** di bilah atas atau dari "Perlu perhatian" di Beranda. Bukan fitur di katalog `features.js`, jadi tidak muncul di rail atau pencarian dan tidak punya izin sendiri:
backend membiarkan siapa pun yang masuk ke perusahaan membuka kotaknya, dan membatasi isinya per peran. Rutenya ditangani langsung oleh `route()` di shell.js (`openApproval`).

- **Tab** (`GET /approvals?tab=waiting|mine|history&limit=50&before_id=`): *Menunggu saya* (ditujukan ke peran pengguna, bukan miliknya sendiri; Owner melihat semua), *Diajukan saya*, *Riwayat* (Owner melihat semua yang sudah diputuskan, peran lain hanya yang terkait dengannya). Muat lainnya memakai `before_id`.
- **Setujui** (`POST /approvals/{id}/approve`): dialog konfirmasi dulu, karena server langsung memposting (atau membatalkan, untuk pengajuan void) dokumennya di transaksi yang sama.
  Bila posting gagal (periode terkunci, stok, limit kredit, dst.) keputusan ikut batal dan pengajuan tetap menunggu; pesan server tampil di dialog dan tombol bisa dicoba lagi.
- **Tolak** (`POST /approvals/{id}/reject`, `alasan` wajib; tombol nonaktif selama alasan kosong atau hanya spasi). Pengajuan posting: dokumen kembali Draft. Pengajuan void: dokumen tetap Posted.
- **Tarik kembali** (`POST /approvals/{id}/cancel`): hanya pada pengajuan milik sendiri yang masih menunggu (tab Diajukan saya).
- **Pembuat tidak bisa memutuskan pengajuannya sendiri.** Tombolnya tidak ditampilkan, tetapi yang menegakkan aturan ini adalah server (403 `approval_self`; juga CHECK di database), bukan layar.
- Pengajuan yang sudah diputuskan orang lain (409 `approval_not_pending`) menampilkan pesan server dan menyegarkan daftar di belakang dialog.
- **Angka lonceng** = jumlah pengajuan menunggu pengguna ini (maks 100, lalu "100+"), dimuat saat masuk perusahaan (`aprBadge()`) dan diperbarui setelah tiap keputusan. Beranda ikut mengisinya dari widget `menunggu_persetujuan` bila ada; bila widget tidak ada, angka dari Kotak Persetujuan dibiarkan.
- **Buka dokumen** menuju layar dokumen sumber bila perannya boleh melihat fiturnya (peta jenis dokumen ke fitur ada di `APR_DOC`). Belum membuka dokumen tertentu langsung: layar dokumen belum punya alamat per dokumen.
- Perubahan backend (kolom tambahan saja, kunci lama tidak berubah): `ApprovalController` kini mengirim `pengaju_nama`, `approver_nama`, `role_penyetuju`, dan `milik_saya` (server yang menentukan, karena `auth/me` tidak memberi id numerik pengguna). Nama dan peran diambil dengan dua query per halaman, bukan per baris.
- Tes PHP baru: `tests/Feature/Platform/ApprovalInboxTest.php` (4 tes: nama dan `milik_saya`, isi tab per pengguna, pembuat tidak bisa memutuskan, alasan tolak wajib + tarik kembali). **Belum pernah dijalankan** (tanpa PHP/MySQL di lingkungan pembuatnya).
- Waktu pengajuan ditampilkan menurut zona waktu peramban.
- Aturan persetujuan sudah punya layar sendiri sejak 4l (lihat bagian di bawah). Belum ada: persetujuan massal, filter tab, dan penelusuran ke dokumen tertentu.

## Aturan Persetujuan (langkah 4l)

`#/aturan_persetujuan`, dibuka dari tombol **Aturan persetujuan** di Kotak Persetujuan (tombol hanya tampil untuk pemegang hak khusus `ubah_preferensi`: Owner dan Admin). Bukan fitur di katalog `features.js`
(prototipe tidak punya layar ini), jadi tidak ada di rail atau pencarian. Lewat alamat langsung tanpa hak itu, layar menampilkan "Tidak ada akses" dan tidak memanggil `/approval-rules`; server tetap menegakkannya (403).

- **Daftar** (`GET /approval-rules` + `GET /approval-rules/options`): dokumen, aksi (Posting / Pembatalan), ringkasan kondisi ("Nominal mulai Rp ...", "Dibuat oleh peran selain ..." atau "Selalu berlaku"), peran penyetuju, status. Aturan nonaktif diredupkan.
  Kunci kondisi yang tidak dikenal layar ditampilkan sebagai "Ketentuan lain: <kunci>" (server memperlakukannya sebagai cocok), dan peran yang tak ada di pilihan sebagai "Peran #id"; keduanya tidak merusak layar.
- **Tambah** (`POST /approval-rules`): jenis dokumen (daftar dari server, ditambah "Semua dokumen" = `*`), aksi, nominal mulai (kosong = berapa pun; angka tanpa pemisah ribuan, "2.500.000" ditolak), peran pembuat yang dikecualikan (centang; kosong = semua peran), peran penyetuju.
  Tanpa nominal dan tanpa peran dicentang, `kondisi_json` dikirim `null`. Aturan ganda (jenis dokumen + aksi sudah ada) dicegah di layar dan oleh server (422).
- **Ubah** (`PUT /approval-rules/{id}`): hanya kondisi, penyetuju, dan status aktif. Jenis dokumen dan aksi dikunci (server mengabaikannya); untuk menggantinya, buat aturan baru.
- **Nonaktifkan** (`DELETE /approval-rules/{id}`): dialog konfirmasi menjelaskan akibatnya (untuk aturan `*`: semua dokumen tanpa aturan khusus bisa dibatalkan tanpa persetujuan). Aturan tidak pernah dihapus karena pengajuan lama merujuknya. **Aktifkan** = `PUT { is_aktif: true }`.
- Cara server memakai aturan (`ApprovalService::requirementFor`): aturan khusus satu jenis dokumen dicoba dulu, baru `*`; yang pertama cocok dipakai; bila tidak ada yang cocok dokumen langsung diposting. Owner dan pengguna berperan penyetuju tidak diminta persetujuan untuk dokumennya sendiri.
  Nominal dibaca dari kolom `nominal` atau `total` dokumen.
- Perubahan backend (kolom/endpoint tambahan, kunci lama tidak berubah): `GET /approval-rules` kini mengirim `approver_role_nama` (satu query untuk seluruh daftar); `GET /approval-rules/options` baru (`roles`: bawaan sistem + milik perusahaan; `doc_types`: jenis dokumen terdaftar di `PostingHandlerRegistry::types()`).
- Tes PHP baru: `tests/Feature/Platform/ApprovalRuleScreenTest.php` (4 tes). **Belum pernah dijalankan** (tanpa PHP/MySQL di lingkungan pembuatnya); jalankan `php artisan test --filter=ApprovalRuleScreenTest`.
- Belum ada: mengatur ambang per peran pembuat selain "bukan peran ini", aturan untuk jenis dokumen yang belum terdaftar di backend (retur, disposisi dsb. muncul otomatis di pilihan begitu modulnya terdaftar), riwayat perubahan aturan di layar (audit log sudah mencatatnya di server).

## Aset Tetap dan Kategori Aset (langkah 4m)

- **Kategori Aset** (`#/kategori_aset`, mesin master, `/asset-categories`): kode (tidak bisa diubah), nama, tiga akun (aset, akumulasi, beban; pilihan dari `/accounts?postable=1`, butuh hak lihat Akun Perkiraan), umur default (bulan, boleh kosong). Nonaktifkan atau hapus; server menolak hapus bila sudah dipakai aset.
- **Aset Tetap** (`#/aset_tetap`, `/fixed-assets`): layar khusus karena mesin master memakai `after_id` dan `is_aktif`, sedangkan aset memakai `before_id`/`next_before_id` dan `status` (aktif | dilepas).
  Daftar dengan cari, filter status dan kategori, Muat lainnya. Klik baris membuka panel: isian, peringatan kunci, dan **jadwal penyusutan** (`GET /fixed-assets/{id}/schedule`: ke-, periode, penyusutan, akumulasi, nilai buku).
- **Kunci**: setelah ada jadwal, harga, residu, umur, tanggal, dan kategori dikunci di layar (server juga menolak, 409 `asset_locked`); nama dan keterangan tetap bisa diubah. Aset `dilepas` baca-saja. PUT hanya mengirim isian yang berubah, karena server menolak kunci keuangan bila jadwal ada walau nilainya sama.
- **Tambah**: kode, nama, kategori, tanggal perolehan, harga (> 0), residu (default 0), umur (kosong = umur default kategori), keterangan. Angka ditulis tanpa pemisah ribuan ("1.500.000" ditolak). Kode ganda: 409 dari server, tampil di panel.
- **Hapus** meminta konfirmasi; aset yang punya jadwal atau disposisi ditolak server dan pesannya tampil di dialog.
- Penyusutan **tidak** dijalankan dari layar ini, tetapi dari Proses Akhir Bulan. Metode hanya garis lurus. Nilai buku saat ini belum ada di daftar (hanya di jadwal).
- Perubahan backend: model `FixedAsset` kini men-serialisasi `tanggal_perolehan` dan `tanggal_mulai_susut` sebagai `Y-m-d` (sebelumnya ISO UTC, yang bisa bergeser sehari di zona waktu Indonesia). Layar tetap memotong 10 karakter pertama bila menerima ISO. **Belum dijalankan**: jalankan tes aset tetap yang sudah ada.
- Catatan teknis: id elemen `#dd` dipakai shell (menu perusahaan); dialog layar baru memakai id lain (`#dde`) agar tidak menulis galat ke elemen tersembunyi.
- Belum ada: Disposisi Aset Tetap (langkah berikutnya), Perubahan Aset, Kategori Aset Tetap Pajak, metode saldo menurun.

## Rekonsiliasi Bank (langkah 4i)
- `#/rekonsiliasi_bank` (modul Kas & Bank, izin `rekonsiliasi_bank`: view / create / update / delete). **Daftar** sesi (`GET /bank-reconciliations`, halaman 50 dengan `before_id`) dengan rekening, periode, saldo koran, selisih, jumlah baris koran belum cocok, status.
  **Mulai rekonsiliasi** (hak create) memilih rekening koran yang belum dipakai sesi (`GET /bank-statements`, 100 terbaru) lalu `POST /bank-reconciliations`.
- **Ruang kerja** (`GET /bank-reconciliations/{id}`): empat bagian + ringkasan. Semua angka (saldo buku, beredar, buku disesuaikan, saldo koran, selisih, jumlah) datang dari server dan tidak dihitung ulang di peramban; setelah tiap perubahan sesi dimuat ulang.
  - *Mutasi koran belum cocok*: **Cocokkan** (dialog kandidat baris buku dengan arah dan jumlah sama, terdekat tanggalnya dulu; hak update) dan **Buat transaksi** (pilih lawan akun dari `GET /accounts?postable=1`, memo; kredit koran jadi Penerimaan, debit koran jadi Pembayaran; langsung diposting dan dipasangkan; hak create). Bila dokumen kena aturan persetujuan, server menolak seluruhnya dan pesannya ditampilkan di dialog.
  - *Transaksi Kasira belum masuk bank*: daftar baca-saja baris jurnal bank yang belum dipasangkan.
  - *Pasangan yang sudah cocok*: kedua sisi, jenis (Otomatis, Manual, Transaksi baru), skor; **Batalkan** (hak update).
  - *Saran / pratinjau*: **Lihat saran** (`GET .../suggestions?toleransi_hari=`) tidak menulis apa pun. **Cocokkan otomatis** (`POST .../auto-match`) menerapkan skor 0,8 ke atas; saran 0,5 sampai 0,8 tetap tampil dengan **Terima** (`POST .../matches`). Toleransi tanggal 0 sampai 30 hari (default 3).
  - **Selesaikan rekonsiliasi** aktif hanya bila server mengirim `bisa_selesai` (tidak ada baris koran belum cocok dan selisih nol). Sesi selesai terkunci; **Buka kembali** (alasan wajib; server menolak bila ada periode Closed beririsan); **Hapus sesi** hanya untuk sesi yang belum selesai.
- Tombol aksi dinonaktifkan selama permintaan berjalan (klik ganda tidak menggandakan permintaan), dan balasan sesi yang terlambat tidak membuka sesi setelah pengguna kembali ke daftar.
- Daftar kerja dibatasi server 500 baris per bagian; layar menampilkan catatan bila batas tercapai.
- Perubahan backend di langkah ini (kolom tambahan saja): `BankReconciliationService::worklist()` kini mengisi tiap `item` dengan `koran` (line_no, tanggal, deskripsi, arah, nominal) dan `buku` (tanggal, nomor_jurnal, memo, arah, nominal) lewat left join. Kunci lama tidak berubah. **Kode PHP ini belum pernah dijalankan.**
- **Service rekonsiliasi belum punya tes PHP** dan baru di langkah ini dipakai dari layar; jalankan alur lengkapnya di Laravel + MySQL sungguhan sebelum dipercaya (terutama Buat transaksi, yang memposting dokumen Kas & Bank).
- Belum ada: pencocokan satu-ke-banyak, mengecualikan baris koran (status `dikecualikan` ada di data tetapi belum ada endpoint), Histori Bank, penelusuran dari pasangan ke dokumen sumber.

## Pengujian layar laporan
`tests/js/laporan.e2e.cjs`: Chromium (Playwright) + server tiruan yang mengikuti bentuk respons backend. Tidak butuh PHP/MySQL.
```
npm i playwright && npx playwright install chromium
node tests/js/laporan.e2e.cjs . /tmp/screenshot
node tests/js/stok.e2e.cjs . /tmp/screenshot      # Barang per Gudang + Kartu Stok (langkah 4f)
node tests/js/akhirbulan.e2e.cjs . /tmp/screenshot # Proses Akhir Bulan + Tutup Tahun (langkah 4g)
node tests/js/koran.e2e.cjs . /tmp/screenshot      # Rekening Koran (langkah 4h)
node tests/js/rekonsiliasi.e2e.cjs . /tmp/screenshot # Rekonsiliasi Bank (langkah 4i)
node tests/js/penerimaan.e2e.cjs . /tmp/screenshot # Penerimaan Penjualan + regresi Pembayaran Pembelian (langkah 4j)
node tests/js/persetujuan.e2e.cjs . /tmp/screenshot # Kotak Persetujuan (langkah 4k)
node tests/js/aturan.e2e.cjs . /tmp/screenshot     # Aturan Persetujuan (langkah 4l)
node tests/js/aset.e2e.cjs . /tmp/screenshot       # Aset Tetap + Kategori Aset (langkah 4m)
# Bila browser Playwright ada di tempat lain: CHROMIUM_PATH=/jalur/ke/chrome node tests/js/....
```

## Rencana langkah
1. Kerangka + masuk + pilih perusahaan + menu menurut izin (selesai)
2. Beranda dari `GET /api/v1/dashboard` (selesai)
3. Pola M (master): Pelanggan, Pemasok, Syarat Pembayaran (3a) dan Barang & Jasa, Satuan, Merek, Gudang, Akun Perkiraan, Pajak (3b) selesai. Sisa master lain (Karyawan, Pengguna, Penomoran, dst.) menyusul bila endpointnya ada
4. Pola D/A (dokumen): Faktur Penjualan/Pembelian (4a, selesai). 4b: Pembayaran Pembelian (selesai). **4j: Penerimaan Penjualan (selesai, backend + layar)**: mesin `payScreen` yang sama dengan Pembayaran Pembelian, entri `penerimaan_penjualan` di `PAYMENTS` (payment.js). Beda konfigurasi: endpoint `/sales-receipts`, kunci alokasi `sales_invoice_id`, jurnal Dr Kas/Bank, Cr Piutang Usaha (`masuk: true`). Kelebihan terima (uang muka penjualan) belum didukung, sama seperti pembayaran pembelian. 4c: Penerimaan, Pembayaran, Pencatatan Beban, Transfer Bank (selesai). 4d: Jurnal Umum dan Penyesuaian Persediaan (selesai; jurnal koreksi dan saldo awal belum). **4k: Kotak Persetujuan (selesai)**. **4l: Aturan Persetujuan (selesai)**. **4m: Aset Tetap + Kategori Aset (selesai)**. Berikutnya: Disposisi Aset Tetap (4n), lalu Saldo Awal dan Penomoran (cek `routes.php` tiap modul)
5. Pola R (laporan): **4e selesai** (Neraca, Laba Rugi, Neraca Saldo, Buku Besar, Umur Piutang, Umur Utang, Histori Akun, Daftar Laporan). **4f selesai** (Barang per Gudang, Kartu Stok). **4g selesai** (Proses Akhir Bulan + Tutup Tahun Buku, pola W). **4h selesai** (Rekening Koran + kelengkapan backend-nya). **4i selesai** (Rekonsiliasi Bank). **4j selesai** (Penerimaan Penjualan). **4k selesai** (Kotak Persetujuan). **4l selesai** (Aturan Persetujuan). **4m selesai** (Aset Tetap, Kategori Aset). Berikutnya: Disposisi (4n)
6. Pengaturan (S/G) dan integrasi (I)
