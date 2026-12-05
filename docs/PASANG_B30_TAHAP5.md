# B30 Tahap 5: revisi RAB Tahunan yang sudah final

Zip ini kumulatif (Tahap 1 sampai 5). Belum pernah dijalankan: semua berkas PHP lolos `php -l` dan direktif Blade seimbang, tetapi tes belum dijalankan (tidak ada MySQL dan Laravel di tempat penulisan).

## Pasang (PowerShell, di root project)
Backup database dulu. Salin isi zip ke root project, timpa berkas lama, lalu:

```powershell
php artisan migrate
php artisan optimize:clear
composer dump-autoload
php artisan test --filter="BudgetPlanRevisionWebTest|BudgetPrintWebTest|BudgetRealizationWebTest|BudgetMonthlyWebTest|BudgetPlanWebTest|BudgetRequestWebTest|BudgetMonitorWebTest|PermissionAuditWebTest|RbacTest"
```

Ada 1 migrasi baru (`2026_12_21_000001_b30_revisi_rab_tahunan`): empat kolom nullable/berdefault, tanpa mengubah data lama. RbacSeeder tidak perlu dijalankan ulang (memakai fitur `pengajuan_anggaran`).

Berkas Tahap 1 sampai 4 yang diubah lagi di tahap ini: `BudgetPlanService`, `BudgetRequestService`, `BudgetMonthlyService`, `BudgetRequestPrinter`, `BudgetPlanController`, `BudgetRequestController`, `BudgetRequest` (model), `routes/web/batch29.php`, `budget-requests/show.blade.php`, `budget-plans/form.blade.php`. Kalau ada yang Anda ubah sendiri setelah zip Tahap 4, bandingkan dulu sebelum menimpa.

## Aturan revisi
1. RAB Tahunan final tidak pernah diubah. Tombol **Buat revisi RAB Tahunan** (halaman detail RAB yang berlaku) menyalin item ke RAB Tahunan baru berstatus draft (revisi ke-1, ke-2, dst). Revisi melewati alur yang sama: Penyusun, Akuntan, Owner.
2. Selama revisi belum final, RAB lama tetap menjadi acuan RAB Bulanan. Revisi yang ditolak tidak mengubah apa pun; ia diubah lalu diajukan ulang.
3. Satu RAB Tahunan hanya punya satu revisi (dijaga unique `revisi_dari_id`). Revisi dari revisi diperbolehkan setelah revisi sebelumnya final.
4. Item yang sedang dipakai RAB Bulanan (menunggu atau disetujui) terkunci di revisi: tidak boleh dihapus, dan uraian, volume, harga satuan, serta kode akunnya tidak boleh berubah. Spesifikasi, sumber harga, kategori, bulan rencana, dan tanda online tetap bisa diubah. Item lain bebas diubah, dihapus, atau ditambah.
5. Saat revisi final (dalam transaksi persetujuan): RAB Bulanan dipindah ke revisi (`rab_tahunan_id`, `plan_item_id`, dan kunci sekali pakai `claim_item_id` ikut pindah ke item padanan), RAB lama ditandai `digantikan_oleh_id` dan menjadi arsip (status tetap disetujui, tetap bisa dibuka dan dicetak dengan penanda ARSIP). Gagal = persetujuan batal.
6. Pengecekan kunci diulang saat revisi diajukan dan saat final, jadi RAB Bulanan yang mengambil item setelah revisi dibuat tidak bisa terlewat.
7. Menu Anggaran tidak disentuh oleh revisi. RAB Bulanan yang sudah disetujui sudah menulis angkanya sendiri.
8. RAB Bulanan berstatus draft atau ditolak yang memilih item yang dibuang di revisi akan kehilangan baris itu (total dihitung ulang, tercatat di Log Aktivitas).
9. Yang boleh membuat revisi: pemegang hak `pengajuan_anggaran` > create, dan hanya untuk divisinya sendiri (role lintas divisi di config/rab.php bebas).

## Cek manual
- Buka RAB Tahunan final, buat revisi, ubah harga item yang belum dipakai. Item yang sudah dipakai RAB Bulanan harus tampil terkunci di form (JS belum pernah dibuka di browser).
- Ajukan revisi, setujui sampai final, lalu buka RAB Bulanan lama dan RAB Tahunan lama (harus tampil "digantikan").
- Cetak PDF revisi dan arsip: pita status memuat "REVISI KE-N" dan "ARSIP".

## Keputusan dan batasan
- Revisi tidak menulis ke Anggaran dan tidak mengubah angka RAB Bulanan yang sudah ada. Kalau harga di revisi lebih rendah dari yang sudah disetujui bulanan, ringkasan "selisih terhadap RAB" memakai RAB revisi untuk item yang tidak terkunci.
- Dua proses yang berbarengan (pengajuan RAB Bulanan dan finalisasi revisi) saling mengunci baris RAB acuan. Pada benturan langka, MySQL bisa membatalkan salah satu dengan pesan deadlock; ulangi aksinya.
- Lampiran RAB lama tidak disalin ke revisi. Lampirkan penawaran vendor terbaru di halaman revisi.
- Perubahan pada PermissionAuditWebTest tidak saya buat karena berkasnya tidak ada di zip. Route baru `rab-tahunan/{id}/revisi` (POST) memakai hak `pengajuan_anggaran` > create.
