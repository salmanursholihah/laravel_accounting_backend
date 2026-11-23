# NEXT SESSION (diperbarui setelah 7D-3b3)

## Posisi terakhir
- Step 1-6, 7A, 7B, 7C-1, 7C-2/3, 7D-1, 7D-2, 7D-3a ditulis. **Tidak ada satu pun tes yang pernah dijalankan** (sandbox penulis tanpa PHP/MySQL; hanya keseimbangan kurung yang dicek).

## Yang harus Anda lakukan dulu
0d. Pasang patch_7d3b3 SETELAH patch_7d3b2 (migrasi 2026_11_24_170001: `php artisan migrate`; tes: `--filter=LegacyAssetTest`, lalu `--filter=FixedAssetTest`, `--filter=AssetChangeTest`, `--filter=AssetLocationTest`, `--filter=AssetDisposalTest` karena rumus, update aset, dan laporan lokasi disentuh).
0c. Pasang patch_7d3b2 SETELAH patch_7d3b1 (ada migrasi 2026_11_23_160001: `php artisan migrate`; tes: `--filter=AssetChangeTest`, lalu `--filter=FixedAssetTest` karena rumus penyusutan disentuh).
0b. Pasang patch_7d3b1 (tanpa migrasi; tes: `--filter=DepreciationVoidTest`). Zip proyek terbaru Anda sudah memuat 7D-3a; bila belum, pasang patch_7d3a dulu.
0a. Pasang JUGA patch_7d3a setelah patch_7d2 (migrasi 2026_11_22_150001; tes: `--filter=AssetLocationTest`).
0. Pasang patch_7d2 di atas zip ini (laravel_accounting_backend_1.zip, sudah berisi 7D-1). Jalankan `php artisan migrate` (migrasi 2026_11_21_140001) dan `php artisan route:clear`.
   Prioritas tes baru: `php artisan test --filter=AssetDisposalTest`.
1. (riwayat) Urutan pasang sebelumnya: zip step7a -> patch_7b -> patch_7c1 -> patch_7c2 -> patch_7d1.
   patch_7d1 menimpa `config/app.php` (hanya menambah satu provider; bila Anda punya perubahan lokal di berkas itu, tambahkan manual
   `App\Modules\FixedAssets\FixedAssetsServiceProvider::class,` setelah PurchasingServiceProvider) dan `PeriodCloseService.php`.
2. `php artisan route:clear`, `php artisan migrate:fresh --seed`, `php artisan test` di MySQL 8 asli.
   Prioritas: FixedAssetTest, BankReconciliationTest, ReconciliationMatcherTest, PeriodCloseTest, BankStatementTest, StockRecalcTest, CashBankTest.
3. Kirim baris yang merah. Titik rawan 7D: composite FK ke `journals`/`accounting_periods`, `whereNotExists` + `whereColumn` di PeriodCloseService,
   `AccountingPeriod::lockForUpdate()`, dan `company_settings` (tes memakai updateOrInsert).

## Celah yang diketahui
- 7D: lihat DECISIONS.md (status `failed` pada checklist adalah keputusan saya yang perlu dikonfirmasi; void penyusutan sudah ada sejak 7D-3b1; aset lama sebelum pembukuan SUDAH didukung sejak 7D-3b3, kecuali Disposisi).
- 7C: ALG-09 1-ke-banyak belum; rekonsiliasi pertama bisa selisih karena baris buku lama.
- Penerimaan Penjualan, Retur Penjualan, Retur Pembelian belum ada kodenya.
- `PeriodService::close()` masih primitif; `assertPostable()` tidak mengunci baris periode (7B).

## Langkah berikutnya (tunggu persetujuan sebelum menulis kode)
Usulan: PERBAIKAN Disposisi aset lama (DisposalCalculator: syarat kelengkapan penyusutan dan akumulasi harus memperhitungkan bulan_susut_awal dan akumulasi_awal; kirim berkasnya), lalu 7D-3c (aset fiskal, tarif harus diverifikasi dulu). Pembatalan penyusutan SUDAH selesai di 7D-3b1, lalu 7E transaksi berulang, lalu 7F Penerimaan/Retur. Jangan mulai Tahap 8.

## Titik rawan 7D-2
- Kolom turunan `aktif_key` (virtualAs + UNIQUE) dan CHECK pada migrasi baru.
- `test_void_memulihkan_aset...` mengandaikan jurnal pembalik membawa source_type/source_id yang sama (nilai bersih 1-2100 = 0); bila merah, cek JournalService::reverse.
- `test_periode_terkunci...` mengandaikan PeriodException turunan DomainException.

## Titik rawan 7D-3b1
- `DepreciationService::void` membalik jurnal lewat `JournalService::reverse`; tes mengandaikan pembalik memakai source_type `depreciation_run` dan tipe `reversal`.
- Baris `depreciation_schedules` dan `depreciation_runs` DIHAPUS saat void (supaya periode bisa dijalankan ulang); jejaknya hanya jurnal pembalik + audit_logs.
- Query `distinct()` + `orderBy` + `pluck('a.kode')` pada pemeriksaan jadwal sesudahnya (MySQL 8 ONLY_FULL_GROUP_BY/DISTINCT).
- `test_ditolak_bila_aset_sudah_dilepas...` memakai `PostingOrchestrator::void(docType, id, reason, user)`.

## Titik rawan 7D-3b2
- Migrasi baru: kolom `fixed_assets.susut_rebase_bulan` dan tabel `asset_changes` (FK komposit ke accounts, journals, fixed_assets).
- `DepreciationService::plan` kini bercabang untuk garis lurus: rumus awal bila `susut_rebase_bulan` null atau n < rebase; sisa dasar / sisa umur bila n >= rebase. `test_penyusutan_awal_tanpa_perubahan_tetap_memakai_rumus_lama` menjaga agar aset lama tidak bergeser.
- Dokumen tanpa renovasi tidak punya jurnal: tes mengandaikan JournalRuleEngine::build mengembalikan [] bila semua nominal nol dan orkestrator tetap menulis nomor + status.
- Aturan approval bawaan untuk `asset_change` TIDAK ada (belum diminta).

## Titik rawan 7D-3b3
- Migrasi: `fixed_assets.akumulasi_awal` dan `bulan_susut_awal`. Model FixedAsset belum saya lihat: kolom baru ditulis lewat `forceFill`, jadi tidak bergantung pada `$fillable`.
- `FixedAssetService::create` kini memanggil `FixedAsset::create` lalu `forceFill->save()` untuk kolom aset lama (dua tulis).
- DISPOSISI ASET LAMA BELUM DISESUAIKAN. DisposalCalculator memeriksa kelengkapan penyusutan dan akumulasi dari jadwal; untuk aset lama jumlah jadwal < bulan sebenarnya, jadi kemungkinan besar ditolak `depreciation_not_run` (aman, tapi belum terverifikasi). Perlu: jumlah jadwal + bulan_susut_awal, dan akumulasi = MAX(akumulasi jadwal, akumulasi_awal).
- Laporan Aset per Lokasi sudah memakai COALESCE(akumulasi jadwal, akumulasi_awal).
- `LegacyAssetTest` mengandaikan aturan awal penyusutan bawaan `acquisition_month` (aset 2025-07-15 mulai 2025-07-01 sehingga bulan_susut_awal = 6) dan periode Jan-Des 2026 ada (AccountingPeriod bulan 1 dan 2).
- Tes tidak menguji HTTP (`opening-summary`, akumulasi_awal pada POST/PUT).
