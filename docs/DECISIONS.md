# DECISIONS

## 7B
1. Kebijakan Draft saat tutup bulan = `company_settings.kebijakan_draft_akhir_bulan` (default `warn`). `warn` -> status
   warning, butuh `konfirmasi: true`; `block` -> failed. Draft dan Pending Approval dihitung sama.
2. Jurnal penutup (Keputusan A): diterbitkan saat periode ke-12 masih Open, satu transaksi dengan penutupan periode 12 dan
   tahun buku. `JournalService::assertPostable` tidak dilemahkan. Konsekuensi: periode ke-12 tidak bisa ditutup lewat
   `POST periods/{id}/close` (kode `use_fiscal_year_close`).
3. Laba rugi ditutup langsung ke Laba Ditahan (sesuai Tahap 4). Akun 3-9000 Ikhtisar Laba Rugi tidak dipakai.
4. Periode wajib ditutup berurutan, termasuk lintas tahun buku; periode sebelum tanggal mulai pembukuan dikecualikan.
5. Hasil penutupan dicatat di period_close_logs: `closed` (berhasil), `failed`/`warning` (ditolak). GET close-check tidak mencatat.
6. Buka kembali tahun = hak `buka_kunci_periode` (Owner), alasan wajib; tahun yang lebih baru tidak boleh Closed.
   Hanya periode ke-12 dan tahun yang dibuka; periode 1-11 tetap Closed (buka manual lewat `periods/{id}/reopen`).
   Jurnal penutup dibalik lewat `JournalService::reverseClosing()` (pembalik ditandai is_closing).
7. Tahun buku berikutnya dibuat otomatis saat tutup tahun bila belum ada (tanpa itu semua posting terhenti). Keputusan
   saya sendiri, bukan permintaan eksplisit; mudah dilepas di FiscalYearCloseService::close().
8. Saldo akun laba rugi yang ditutup dihitung dari kolom operasional account_balances (tanpa kolom penutup).
9. Item "na": transaksi berulang, penyusutan aset, rekonsiliasi bank (modulnya belum ada). Draft dihitung dari tabel di
   config/period_close.php; tabel/kolom yang belum ada dilewati otomatis.
10. Hitung ulang HPP tertunda hanya menghalangi bila titik awalnya <= akhir periode (`pendingCountUntil`).

## 7C (Rekonsiliasi Bank)
- Arah mutasi memakai sisi bank: kredit koran = uang masuk = baris jurnal bank DEBIT; debit koran = uang keluar = baris jurnal bank KREDIT. (Asumsi; analisis tidak menetapkan.)
- Rekening koran tidak punya update: salah = hapus lalu buat ulang. Hapus ditolak bila ada baris dicocokkan atau rekonsiliasi `selesai` menutup periodenya.
- Rekening koran wajib seimbang: saldo awal + kredit - debit = saldo akhir. Periode tidak boleh tumpang tindih pada rekening yang sama.
- Rekening bertanda is_kas ditolak untuk rekening koran. Saldo per baris (kolom saldo) disimpan apa adanya, tidak diverifikasi berurutan (urutan CSV bisa terbalik).
- CSV: header wajib, pemisah otomatis , ; tab. '1.000' dibaca seribu (konvensi Indonesia). Maks 5000 baris dan 2 MB per berkas.
- Admin memegang kas_bank 'V' sehingga bisa melihat rekening koran; analisis menyebut hanya Akuntan. Diikuti matriks RBAC apa adanya.
- journalsReconciled() (void) menolak void bila baris jurnal sudah punya reconciliation_item, termasuk sesi `berjalan`; lebih ketat dari analisis, dipertahankan.

## 7C-2 / 7C-3 (Rekonsiliasi Bank, ALG-09)
- Sumber ALG-09: Analisis_Sistem_Akuntansi hlm. 38. Skor = 0.5 + 0.3*(1 - hari/toleransi) + 0.2*tokenOverlap; kandidat: arah sama, nominal sama persis, selisih hari <= toleransi (default 3, 0-30 lewat parameter). >= 0.8 otomatis, 0.5-<0.8 saran (tidak disimpan).
- Pemilihan satu-ke-satu: semua pasangan diurutkan skor turun (seri: selisih hari kecil, id kecil), diambil serakah. Dipilih agar "dua penerimaan nominal sama beda tanggal tidak tertukar" tidak bergantung urutan baris koran.
- ASUMSI: tokenOverlap = |token referensi buku yang ada di deskripsi koran| / |token referensi buku|. Referensi buku = nomor jurnal + memo jurnal + memo baris. Analisis tidak merinci rumusnya.
- BELUM: kasus 1-ke-banyak (subset maks 5). Skema `reconciliation_items` punya unique `uq_ri_stmt` (satu baris koran = satu item). Perlu migrasi bila diminta (7C-4).
- Satu sesi = satu rekening koran (rekening + periode persis sama); tidak ada kolom bank_statement_id di tabel sesi, sehingga dicari lewat rekening + periode. Unique `uq_recon_period` membatasi satu sesi per rekening+periode_selesai.
- selisih = saldo_koran - (saldo_buku - transaksi_beredar). saldo_buku = seluruh baris jurnal akun bank <= periode_selesai (termasuk saldo awal dan pasangan void). transaksi_beredar = baris jurnal bank belum dicocokkan, bukan saldo awal, bukan jurnal yang dibalik/pembalik.
- Baris koran belum cocok tidak dianggap "dijelaskan". Selesai butuh selisih 0 DAN nol baris koran belum cocok.
- KETERBATASAN DIKETAHUI: baris buku lama (sebelum periode koran pertama) yang tidak pernah dicocokkan ikut menjadi "beredar" dan memunculkan selisih pada rekonsiliasi pertama sebuah rekening. Belum ada fitur "tandai sudah bersih sebelum tanggal X". Dicatat sebagai pekerjaan lanjutan.
- Cocok manual mewajibkan arah dan nominal sama (tidak ada pencocokan selisih nominal).
- Transaksi baru: kredit koran -> Penerimaan Kas & Bank, debit koran -> Pembayaran Kas & Bank; tanpa pajak; diposting langsung lewat orkestrator (ALG-02). Bila kena aturan approval, seluruh proses dibatalkan (`approval_required`), sebab pencocokan butuh baris jurnal yang sudah terposting. Status baris koran dicatat `manual`; tipe item `transaksi_baru`. Enum `status_cocok` tidak punya nilai 'transaksi_baru'.
- Buka kembali: wajib alasan; ditolak bila ada periode akuntansi Closed yang beririsan. Status jadi `dibuka_kembali` dan boleh diubah lagi seperti `berjalan`.
- Checklist Akhir Bulan: item `rekonsiliasi_bank` = warning (bukan failed), sesuai ALG-11 ("peringatan"). Hanya rekening yang punya rekening koran beririsan dengan periode yang diperiksa.
- RBAC: Akuntan/Owner penuh, Admin hanya lihat, Kasir tidak punya akses (matriks apa adanya).

## 7D-1 (Aset Tetap, ALG-08)
- Penyusutan hanya garis lurus. Bulanan = (harga - residu) / umur, dipotong ke 4 desimal (bcdiv); bulan terakhir = sisa sehingga nilai buku akhir = residu. Dijaga agar akumulasi tidak melewati harga - residu.
- Awal penyusutan memakai kolom yang SUDAH ada `company_settings.aturan_awal_penyusutan` (default tabel `acquisition_month`, bukan `next_month` seperti usulan saya). Hasilnya disimpan di `fixed_assets.tanggal_mulai_susut` (selalu tanggal 1) saat aset dibuat, jadi mengubah Preferensi tidak mengubah aset lama.
- Jadwal harus berurutan: bulan ke-n hanya bisa diproses bila n-1 bulan sebelumnya sudah ada; kalau tidak ditolak `previous_period_not_run` dan tidak ada yang tertulis. Konsekuensinya penyusutan tidak bisa dikejar sesudah periode terkunci, maka checklist Akhir Bulan memberi status `failed` (memblokir) untuk aset yang belum disusutkan. ALG-11 hanya menyebut gagal untuk hitung ulang HPP dan neraca saldo; ini penyesuaian saya, mohon dikonfirmasi.
- Satu jurnal per (periode, kategori), tanggal = akhir periode, tipe `auto`, source_type `depreciation_run`, source_id = `depreciation_runs.id`. Dr akun beban, Cr akun akumulasi (dari Kategori Aset). Run dengan total 0 tidak membuat jurnal.
- Idempotensi: unique `uq_dep_sched` (aset, jenis, periode) dan `uq_dep_run` (periode, kategori) ditambah pelewatan aset yang sudah punya jadwal. Seluruh periode dalam satu transaksi dengan kunci baris periode.
- Perolehan aset dicatat manual tanpa jurnal perolehan (usulan 3 diterima). Aset dengan tanggal perolehan sebelum tanggal mulai pembukuan ditolak (`before_books_start`), karena butuh akumulasi awal.
- Field keuangan aset (kategori, tanggal, harga, residu, umur) terkunci setelah ada jadwal; hanya nama dan keterangan yang bisa diubah. Akun Kategori Aset terkunci setelah dipakai aset.
- Hak: kategori memakai fitur `kategori_aset`, aset `aset_tetap` (Admin = C), menjalankan penyusutan memakai hak khusus `tutup_periode` (Owner, Akuntan), sama dengan Proses Akhir Bulan.
- Kolom `jenis` ('fiskal') disiapkan di jadwal tetapi belum dipakai.
- (diganti 7D-3b1) Pembatalan penyusutan kini ada. Jurnal penyusutan yang di-void lewat Jurnal Umum tetap TIDAK menghapus baris jadwalnya; pakai Pembatalan Penyusutan.
- Penyusutan otomatis lewat scheduler tidak dibuat (usulan 2 diterima: manual per periode).

## 7D-2 Disposisi Aset (keputusan yang saya ambil, mohon dikonfirmasi)
1. Penyusutan wajib lengkap SAMPAI BULAN SEBELUM bulan pelepasan (bulan pelepasan sendiri tidak disusutkan). Bila periode bulan pelepasan
   sudah terlanjur disusutkan, akumulasinya ikut dihitung. Belum lengkap = `depreciation_not_run`; ada jadwal sesudah bulan pelepasan = `depreciation_after_disposal`.
2. Laba dan rugi memakai satu akun sistem `laba_rugi_pelepasan_aset` (7-1000): Kredit bila laba, Debit bila rugi (sesuai Tahap 4).
3. Nilai pelepasan 0 = penghapusan (write-off), tanpa akun penerimaan; seluruh nilai buku menjadi rugi.
4. Akun penerimaan harus bertipe `asset` (kas/bank/piutang), aktif, bukan akun induk.
5. Angka (akumulasi, nilai buku, laba/rugi) dihitung ulang saat POSTING di dalam transaksi dengan aset terkunci, bukan saat draf.
6. Void memulihkan aset ke `aktif`, tetapi DITOLAK bila penyusutan bulan setelah bulan pelepasan sudah dijalankan (jadwal akan bolong
   karena belum ada pembatalan penyusutan) atau jurnal penerimaan sudah direkonsiliasi bank.
7. Satu disposisi aktif per aset, dijaga UNIQUE pada kolom turunan `aktif_key` (NULL bila void).
8. Jurnal disposisi tidak melewati gate approval: modul Approval tidak ada di zip ini. Aturan approval bawaan `asset_disposal` (Tahap 7) berlaku begitu modul itu terpasang.

## 7D-3a (keputusan yang saya ambil, mohon dikonfirmasi)
1. Tarif saldo menurun disimpan dalam PERSEN per tahun (0 < tarif <= 100, 6 desimal); bulanan = nilai buku awal x tarif / 1200, dipotong ke 4 desimal. Bulan ke-umur menutup sisa sampai residu (ALG-08).
2. Metode/tarif tidak bisa diubah setelah aset punya jadwal penyusutan (sama dengan field keuangan lain); perubahan lewat Perubahan Aset (7D-3b).
3. Lokasi: pohon maksimum 8 tingkat, siklus ditolak, lokasi berisi aset aktif tidak bisa dinonaktifkan, lokasi yang pernah dipakai tidak bisa dihapus (nonaktifkan saja).
4. Pindah Aset: tanpa jurnal dan tanpa status draf; riwayat hanya ditambah. Lokasi awal aset diisi saat membuat aset (tanpa baris riwayat). Perubahan location_id lewat update aset sengaja tidak tersedia agar semua perpindahan tercatat.
5. Hak: master lokasi dan Pindah Aset memakai fitur `pindah_aset`; laporan memakai `aset_per_lokasi`. Laporan Aset per Lokasi hanya aset aktif, per lokasi langsung (tanpa roll-up ke induk), nilai buku = harga - akumulasi terakhir.

## 7D-3b1 Pembatalan Penyusutan (keputusan yang saya ambil, mohon dikonfirmasi)
1. Void bekerja per PERIODE (semua kategori sekaligus), bukan per aset atau per kategori. Alasan wajib. Hak: fitur khusus `tutup_periode` (sama dengan menjalankan penyusutan).
2. Periode harus Open; periode Closed ditolak (`period_closed`), buka kembali dulu. Jurnal pembalik memakai tanggal asli (akhir periode) karena periodenya Open.
3. Hanya periode TERAKHIR per aset yang boleh dibatalkan: bila ada aset yang ikut sudah punya jadwal di periode sesudahnya, ditolak (`later_depreciation_exists`).
4. Ditolak bila ada aset yang dilepas pada bulan itu atau sesudahnya (`asset_disposed`), karena akumulasi sudah dipakai disposisi; void disposisinya dulu.
5. Jurnal dibalik lewat JournalService::reverse (jurnal asli tetap ada). Jurnal yang sudah dibalik lewat Jurnal Umum dilewati tanpa error.
6. Baris `depreciation_schedules` dan `depreciation_runs` DIHAPUS (bukan ditandai void) supaya UNIQUE uq_dep_run/uq_dep_sched tidak menghalangi jalan ulang; jejak = jurnal pembalik + audit_logs (aksi `void`, snapshot run_ids dan total). Alternatif (kolom void + ubah UNIQUE) butuh migrasi; bilang bila Anda lebih suka itu.
7. Setelah void, field keuangan aset terbuka lagi (aturan "terkunci setelah ada jadwal" berlaku per keberadaan jadwal).

## 7D-3b2 Perubahan Aset (keputusan Anda + yang saya ambil)
Keputusan Anda: (1) berlaku mulai BULAN BERIKUTNYA setelah bulan tanggal dokumen; (2) DITOLAK bila periode sesudahnya sudah disusutkan.
1. Jenis perubahan: tambahan harga (renovasi, ada jurnal Dr Aset // Cr Kas/Bank/Hutang), umur baru (total bulan), residu baru. Revaluasi tidak termasuk.
2. Syarat posting: aset aktif; penyusutan sampai bulan dokumen LENGKAP (`depreciation_not_run`); tidak ada penyusutan sesudah bulan dokumen (`depreciation_after_change`, batalkan lewat Pembatalan Penyusutan); aset belum habis disusutkan pada bulan dokumen (`asset_fully_depreciated`).
3. Rumus: bulan yang sudah disusutkan tidak diubah. Mulai bulan ke-n0 (n0 = bulan dokumen + 1): garis lurus = (harga baru - residu baru - akumulasi) / (umur baru - (n0 - 1)), dipotong 4 desimal; bulan terakhir menutup sisa. Saldo menurun tetap memakai rumus nilai buku awal x tarif; harga/umur barunya otomatis terpakai. Penanda: `fixed_assets.susut_rebase_bulan`.
4. Validasi: umur baru >= n0; residu baru < harga baru; akumulasi <= dasar baru (`accumulated_exceeds_base`); minimal satu perubahan (`no_change`). Akun sumber wajib bila ada tambahan harga: akun aset atau kewajiban, aktif, bukan induk.
5. Koreksi tanpa renovasi tidak membuat jurnal (hanya nomor dan status).
6. Void memulihkan snapshot (harga, residu, umur, penanda) yang disimpan di dokumen. Ditolak bila: ada perubahan yang lebih baru atas aset yang sama (void berurutan terbalik), ada penyusutan sejak bulan berlaku, aset sudah dilepas, atau jurnal renovasi sudah direkonsiliasi.
7. Hak: fitur `perubahan_aset_tetap` (Admin = C, Akuntan = F); Posting/Void lewat `documents/asset_change/{id}/post|void`. Penomoran `asset_change` (prefix PAT) ditambah di config/numbering.php.
8. Disposisi memakai harga/umur aset terkini, jadi sesudah renovasi nilai buku disposisi ikut harga baru.

## 7D-3b3 Migrasi aset lama (keputusan yang saya ambil, mohon dikonfirmasi)
1. Aset lama = tanggal perolehan < `companies.tanggal_mulai_pembukuan`. `akumulasi_awal` WAJIB untuk aset lama (boleh 0, `opening_required`) dan DITOLAK > 0 untuk aset baru (`opening_not_allowed`).
2. `akumulasi_awal` = akumulasi per AKHIR BULAN SEBELUM bulan mulai pembukuan (bila pembukuan mulai di tengah bulan, bulan itu tetap disusutkan penuh oleh sistem). Angka ini angka pengguna dari buku lama, tidak harus sama dengan garis lurus murni.
3. `bulan_susut_awal` = selisih bulan dari `tanggal_mulai_susut` sampai bulan mulai pembukuan (min 0). Bulan pertama di sistem = bulan_susut_awal + 1. Tanggal mulai susut tetap dari tanggal perolehan (aturan awal penyusutan berlaku seperti aset biasa), sehingga nomor bulan di jadwal adalah umur aset sebenarnya.
4. Rumus bulan pertama memakai cabang hitung ulang 7D-3b2: `susut_rebase_bulan` = bulan_susut_awal + 1, jadi bulanan = (harga - residu - akumulasi_awal) / (umur - bulan_susut_awal). Dengan begitu angka akumulasi pengguna dihormati dan nilai buku akhir tetap = residu. Saldo menurun memakai nilai buku awal = harga - akumulasi, tanpa cabang khusus.
5. Validasi: akumulasi <= dasar (`opening_exceeds_base`); bulan_susut_awal = 0 berarti akumulasi harus 0; bulan_susut_awal >= umur berarti akumulasi harus = dasar (`opening_invalid`). Aset yang sudah habis tidak ikut penyusutan.
6. TIDAK ada jurnal saldo awal dari modul aset. Saldo akun Aset Tetap dan Akumulasi Penyusutan tetap diisi lewat Saldo Awal (Tahap 2b). Untuk mencocokkan, `GET fixed-assets/opening-summary` memberi total harga dan akumulasi awal per kategori beserta akun kategori. Cocokkan manual; tidak ada pengecekan otomatis ke buku besar (usulan lanjutan).
7. Harga di ringkasan = harga SEBELUM Perubahan Aset pertama yang diposting (yaitu harga saat pembukuan dimulai).
8. Perubahan Aset atas aset lama baru boleh pada/ sesudah bulan pertama pembukuan (`change_before_books_start`); sisanya memakai aturan 7D-3b2. Void Perubahan memulihkan `susut_rebase_bulan` ke bulan_susut_awal + 1.
9. Menutup celah 7D-3b2: field keuangan aset ditolak diubah (`asset_locked`) selama ada Perubahan Aset terposting, walau penyusutan sudah dibatalkan (sebelumnya penanda hitung ulang bisa tertimpa).
10. BELUM: Disposisi aset lama. DisposalCalculator tidak ada di berkas yang saya terima, jadi tidak saya ubah. Lihat NEXT_SESSION.md.

## B29 (Pengajuan Anggaran / RAB) - keputusan yang saya ambil, mohon dikonfirmasi
1. Modul terpisah dari ApprovalService/Kotak Persetujuan: yang lama satu tingkat dan terikat posting/void jurnal (ALG-02); RAB dua tahap dan tidak membuat jurnal.
2. Tahap dan role di `config/rab.php` (Akuntan lalu Owner = final). Hak memutuskan = nama role tahap, bukan hak RBAC; hak RBAC `pengajuan_anggaran` hanya mengatur buka/susun.
3. Owner TIDAK bisa melompati tahap Akuntan bila perusahaan punya Akuntan aktif (berbeda dari ApprovalService yang mengizinkan Owner selalu memutuskan). Bila tidak ada Akuntan aktif, tahap itu dilewati otomatis agar tidak macet (`lewati_bila_role_kosong`).
4. Mengikuti DECISIONS #4 (7B): tahap yang rolenya sama dengan pengaju dilewati. Owner yang mengajukan tetap ditinjau Akuntan; bila tidak ada Akuntan, RAB langsung disetujui dan diterapkan (tercatat di audit).
5. Nomor RAB diberikan saat pertama kali diajukan (bukan saat draft) agar tanpa celah (ALG-01); mengajukan ulang tidak mengganti nomor.
6. Penerapan: kunci `budgets` = (nama = judul RAB, tahun, akun, bulan). Baris yang sudah ada DIGANTI (bukan ditambah); nilai lama disimpan di `nominal_sebelumnya`.
7. Akun yang boleh dianggarkan sama dengan menu Anggaran (pendapatan, HPP, beban, pendapatan/beban lain) tetapi wajib aktif dan bukan akun induk.
8. RAB yang sudah disetujui tidak bisa diubah/dihapus; revisi dilakukan dengan RAB baru (judul dan tahun sama) sehingga nominal lama tercatat.
9. BELUM dijalankan: seluruh kode ditulis tanpa PHP/MySQL di lingkungan penulis (hanya `php -l`). Jalankan tes di MySQL asli.
10. (B29 step 2) Lampiran RAB memakai tabel `files` yang sudah ada + tabel penghubung; disimpan di disk privat, diunduh lewat route berhak akses. Terkunci bersama RAB saat diajukan (sama seperti isi RAB). Validasi jenis memakai `mimes` (bukan `extensions`, yang baru ada di Laravel 11) ditambah cek ekstensi di service.
11. (B29 step 3) Monitor Anggaran: RAB menunggu hanya ditampilkan sebagai informasi ("Jika disetujui"), tidak dijumlahkan ke anggaran atau sisa pagu. Ambang status akun biaya 90% dan 100% adalah pilihan saya; ubah di `BudgetMonitorController::status()` bila kebijakan berbeda. Tidak ada subtotal gabungan karena pendapatan dan biaya tidak boleh dijumlahkan.
12. (B29 step 4) PDF RAB: desain cetakan aktif dipakai bila ada; lanskap = matriks 12 bulan, potret = daftar (pilihan saya karena matriks 14 kolom tidak muat di potret). Tanda tangan default diturunkan dari jejak persetujuan, bukan dari label statis. RAB yang belum final selalu diberi pita status. Logo belum didukung.
