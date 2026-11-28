# Prompt lanjut setelah Batch 20

Proyek: Kasira (Laravel, panel Blade `/panel/*`, API `/api/v1` untuk Flutter dan toko online). Semua 88 fitur SPA sudah punya halaman Web.
Batch 20 menambah: Toko Aplikasi (`accurate_store`), e-Faktur Coretax (`e_faktur_ctas`), Analisa AI (`analisa_ai`), dan mengganti SPA `/app` dengan pengalihan ke `/panel`.

## Berkas B20
- Migrasi `2026_12_01_000001_b20_toko_ctas_ai.php`: `ctas_settings`, `ai_configs`, `ai_queries`.
- Layanan: `Services/Tax/CtasInvoiceService`, `Services/Ai/{AiConfigService,BusinessSnapshotService,AiAnalysisService}`, `Services/Integration/AppCatalogService`.
- Controller Web: `Tax/CtasController`, `Reports/AiAnalysisController`, `Settings/AppStoreController`. Rute: `routes/web/batch20.php`.
- Tes: `AppStoreWebTest`, `CtasWebTest`, `AiAnalysisWebTest`.

## Keputusan yang perlu diingat
- e-Faktur: hanya ekspor XML untuk diunggah manual ke Coretax; tidak ada koneksi DJP. TrxCode `04` otomatis bila kode pajak memakai DPP nilai lain (dpp_pembilang < dpp_penyebut).
- Analisa AI: hanya angka agregat yang dikirim; nama pelanggan disamarkan kecuali `kirim_nama` aktif. AI tidak mengakses basis data dan tidak menjalankan SQL.
- SPA lama dipindah ke `storage/arsip_spa/` oleh `pasang_batch20.php` (bukan dihapus).

## Langkah berikutnya
1. Kirim hasil `php artisan test --filter="AppStoreWebTest|CtasWebTest|AiAnalysisWebTest|PaymentTermWebTest"`.
2. Cocokkan XML Coretax dengan templat DJP (uji satu faktur).
3. Pembersihan: 17 berkas `routes/*.php` yang tidak dimuat, `IntegrationServiceProvider`, controller modul lama. Cek dulu dengan `php artisan route:list`, satu commit per jenis.
