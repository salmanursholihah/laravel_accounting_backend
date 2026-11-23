# CHANGELOG

## 7D-1 - Aset Tetap dan Penyusutan garis lurus (ditulis, belum terverifikasi tes)
Baru:
- Migrasi `2026_11_20_130001_create_fixed_asset_tables.php`: `asset_categories`, `fixed_assets`, `depreciation_runs`, `depreciation_schedules`
- Modul `app/Modules/FixedAssets/` (provider, model, FixedAssetException, AssetCategoryService, FixedAssetService, DepreciationService, 3 controller, routes)
- Rute: `asset-categories` (CRUD), `fixed-assets` (CRUD + `{id}/schedule`), `periods/{id}/depreciation-preview`, `periods/{id}/depreciation` (hak khusus tutup_periode)
- Tes: `tests/Feature/FixedAssets/FixedAssetTest.php`
Diubah:
- `config/app.php`: provider `FixedAssetsServiceProvider` ditambahkan di akhir daftar modul.
- `PeriodCloseService`: item `penyusutan_aset` tidak lagi "na": na (tanpa aset aktif) / ok / failed (ada aset belum disusutkan).

## 7C-2 dan 7C-3 - Sesi rekonsiliasi bank, ALG-09, checklist Akhir Bulan (ditulis, belum terverifikasi tes)
Baru:
- `CashBank/Models/BankReconciliation.php`, `ReconciliationItem.php`
- `CashBank/Reconciliation/ReconciliationMatcher.php` (ALG-09 murni), `BankReconciliationService.php`
- `CashBank/Http/Controllers/BankReconciliationController.php`
- Rute `api/v1/bank-reconciliations` (fitur `rekonsiliasi_bank`): GET daftar, POST buat dari `bank_statement_id`, GET/DELETE `{id}`,
  GET `{id}/suggestions`, POST `{id}/auto-match`, POST `{id}/matches`, DELETE `{id}/matches/{itemId}`, POST `{id}/transactions`,
  POST `{id}/complete`, POST `{id}/reopen`
- Tes: `ReconciliationMatcherTest` (murni), `BankReconciliationTest`
Diubah:
- `CashBank/Reconciliation/routes.php`: memuat rute koran (tetap) + rute rekonsiliasi di satu berkas.
- `Accounting/Periods/Close/PeriodCloseService.php`: item `rekonsiliasi_bank` tidak lagi "na": `warning` bila ada rekening koran di periode yang belum punya rekonsiliasi `selesai`.
- `tests/Feature/Accounting/PeriodCloseTest.php`: asersi lama "na" untuk rekonsiliasi diganti "ok"; tes baru rekonsiliasi.
Skema: tidak ada migrasi baru.

## 7B - Akhir Bulan dan Tutup Tahun (ALG-11)
Baru:
- `Accounting/Periods/Close/PeriodCloseService.php`, `FiscalYearCloseService.php`, `PeriodCloseException.php`
- `Accounting/Http/Controllers/PeriodCloseController.php`, `config/period_close.php`
- `tests/Feature/Accounting/PeriodCloseTest.php`
- Endpoint (prefix api/v1): `GET periods/{id}/close-check`, `GET periods/{id}/close-logs`, `POST periods/{id}/close`,
  `GET fiscal-years/{id}/close-preview`, `POST fiscal-years/{id}/close`, `POST fiscal-years/{id}/reopen`
Diubah:
- `Ledger/JournalDraft.php`: parameter `closing` (default false).
- `Ledger/JournalService.php`: `post()` menandai jurnal penutup/pembaliknya (`is_closing`, kolom saldo *_penutup);
  metode baru `reverseClosing()`. `reverse()` tetap menolak jurnal penutup.
- `Stock/Recalc/StockRecalcService.php`: `pendingCountUntil()`; `pendingCount()` tidak berubah.
- `Accounting/routes.php`: enam rute di atas.
Skema: tidak ada migrasi baru (`period_close_logs` dan `company_settings.kebijakan_draft_akhir_bulan` sudah ada).

## 7A - Hitung ulang HPP transaksi mundur (lihat zip 7A)

## 7C-1 Rekening Koran (ditulis, belum terverifikasi tes)
- BARU: Models BankStatement/BankStatementLine; Reconciliation/BankStatementCsvParser, BankStatementService; BankStatementController; Reconciliation/routes.php (5 rute `bank-statements`, fitur `rekening_koran`).
- DIUBAH: CashBankServiceProvider (+ load routes Reconciliation).
- Tes: BankStatementCsvParserTest (murni), BankStatementTest. Tidak ada migrasi baru (tabel sudah ada sejak skema awal).

## 7D-2 Disposisi Aset Tetap (belum terverifikasi tes)
- Migrasi 2026_11_21_140001: tabel `asset_disposals` (+ UNIQUE `aktif_key` satu disposisi aktif per aset) dan kolom `fixed_assets.tanggal_dilepas`.
- `app/Modules/FixedAssets/Disposal/*`: DisposalCalculator, AssetDisposalService (draf), AssetDisposalPostingHandler (orkestrator ALG-02, aturan jurnal ALG-04).
- Endpoint `asset-disposals` (daftar, pratinjau, detail, buat, ubah, hapus); Posting/Void lewat `documents/asset_disposal/{id}/post|void`.
- FixedAssetService: aset berstatus dilepas tidak bisa diubah; aset yang punya disposisi tidak bisa dihapus.
- Tes: tests/Feature/FixedAssets/AssetDisposalTest.php.

## 7D-3a Lokasi, Pindah Aset, Saldo Menurun (belum terverifikasi tes)
- Migrasi 2026_11_22_150001: `asset_locations` (pohon, FK komposit), `asset_transfers` (append-only), `fixed_assets.location_id` dan `tarif_tahunan`.
- `FixedAssets/Locations/*` (AssetLocationService, AssetTransferService), AssetLocationController, routes `asset-locations`, `asset-location-report`, `asset-transfers`.
- Penyusutan saldo menurun di DepreciationService (nilai buku awal bulan x tarif%/12, bulan terakhir menutup ke residu); metode dan tarif terkunci setelah ada jadwal.
- Tes: tests/Feature/FixedAssets/AssetLocationTest.php.

## 7D-3b1 Pembatalan Penyusutan (belum terverifikasi tes)
- `DepreciationService::void()` dan `show()`; `DepreciationController::void/show`.
- Endpoint: `POST api/v1/periods/{id}/depreciation/void` (body `alasan`; hak `tutup_periode`), `GET api/v1/periods/{id}/depreciation` (ringkasan run per kategori; hak `aset_tetap` view).
- Pesan `depreciation_after_disposal` di DisposalCalculator kini menyebut Pembatalan Penyusutan.
- Tes: tests/Feature/FixedAssets/DepreciationVoidTest.php (11 tes).

## 7D-3b2 Perubahan Aset (belum terverifikasi tes)
- Migrasi 2026_11_23_160001: `asset_changes`, `fixed_assets.susut_rebase_bulan`.
- `FixedAssets/Changes/*`: AssetChangeCalculator, AssetChangeService (draf, pratinjau), AssetChangePostingHandler (orkestrator ALG-02); model AssetChange; AssetChangeController.
- Endpoint: `asset-changes` (daftar, `preview`, detail, buat, ubah, hapus); Posting/Void lewat `documents/asset_change/{id}/post|void`.
- DepreciationService::plan: cabang garis lurus sesudah Perubahan Aset. FixedAssetService: pesan kunci kini menyebut Perubahan Aset. config/numbering.php: `asset_change`.
- Tes: tests/Feature/FixedAssets/AssetChangeTest.php (14 tes).

## 7D-3b3 Migrasi aset lama dengan akumulasi awal (belum terverifikasi tes)
- Migrasi 2026_11_24_170001: `fixed_assets.akumulasi_awal` (null = bukan aset lama) dan `fixed_assets.bulan_susut_awal` (default 0).
- FixedAssetService: aset dengan tanggal perolehan sebelum `companies.tanggal_mulai_pembukuan` kini DITERIMA bila `akumulasi_awal` diisi (sebelumnya ditolak `before_books_start`). Method baru `opening()` dan `openingSummary()`. `akumulasi_awal` masuk FIELD_KEUANGAN.
- DepreciationService::plan: bulan berurutan dihitung `jumlah jadwal + bulan_susut_awal`; periode yang jatuh sebelum pembukuan dilewati; akumulasi bulan pertama = `akumulasi_awal`.
- AssetChangeCalculator: syarat kelengkapan penyusutan dan akumulasi memperhitungkan aset lama; tanggal sebelum bulan pertama pembukuan ditolak (`change_before_books_start`).
- AssetLocationService::report: nilai buku aset lama yang belum punya jadwal = harga - akumulasi awal.
- Endpoint baru: `GET api/v1/fixed-assets/opening-summary` (hak `aset_tetap` view). `POST/PUT fixed-assets` menerima `akumulasi_awal`.
- Tes: tests/Feature/FixedAssets/LegacyAssetTest.php (15 tes).
