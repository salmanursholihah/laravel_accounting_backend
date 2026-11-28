<?php
/**
 * Batch 16: Transfer Pemasok. Mendaftarkan handler posting, penomoran, tutup periode, menu, dan label galat.
 * Aman dijalankan ulang. Jalankan dari root proyek:  php pasang_batch16.php
 */
$root = getcwd();
$ok = true;

/** Sisipkan $baru sesudah baris pertama yang memuat $jangkar. Lewati bila $cek sudah ada di berkas. */
function sisip(string $rel, string $cek, string $jangkar, string $baru, string $nama): bool
{
    global $root;
    $p = "$root/$rel";
    if (! is_file($p)) { echo "[GAGAL] $rel tidak ditemukan. Jalankan dari root proyek.\n"; return false; }
    $c = file_get_contents($p);
    if (str_contains($c, $cek)) { echo "[SUDAH] $nama\n"; return true; }
    $nl = str_contains($c, "\r\n") ? "\r\n" : "\n";
    $lines = explode("\n", str_replace("\r\n", "\n", $c));
    $out = []; $done = false;
    foreach ($lines as $ln) {
        $out[] = $ln;
        if (! $done && str_contains($ln, $jangkar)) { foreach (explode("\n", $baru) as $b) { $out[] = $b; } $done = true; }
    }
    if (! $done) { echo "[PERHATIAN] $nama: baris jangkar \"$jangkar\" tidak ditemukan di $rel. Tambahkan manual:\n$baru\n"; return false; }
    file_put_contents($p, implode($nl, $out));
    echo "[OK] $nama\n";
    return true;
}

$ok &= sisip('app/Providers/CashBankServiceProvider.php', 'SupplierTransferPostingHandler;',
    'use App\Services\CashBank\Posting\BankTransferPostingHandler;',
    'use App\Services\CashBank\Posting\SupplierTransferPostingHandler;', 'Provider: use handler');
$ok &= sisip('app/Providers/CashBankServiceProvider.php', 'new SupplierTransferPostingHandler()',
    'new BankTransferPostingHandler(),',
    '            new SupplierTransferPostingHandler(),', 'Provider: daftarkan handler posting');
$ok &= sisip('config/numbering.php', "'supplier_transfer'", "'bank_transfer' =>",
    "        'supplier_transfer' => ['label' => 'Transfer Pemasok', 'prefix' => 'TP'],", 'Penomoran TP');
$ok &= sisip('config/period_close.php', "'supplier_transfer'", "'bank_transfer' =>",
    "        'supplier_transfer' => ['supplier_transfers', 'Transfer Pemasok'],", 'Tutup periode');
$ok &= sisip('app/Support/Web/Navigation.php', "'label' => 'Transfer Pemasok'", "'label' => 'Transfer Bank'",
    "            ['label' => 'Transfer Pemasok', 'route' => 'web.docs.supplier_transfer.index', 'match' => 'web.docs.supplier_transfer.*', 'fitur' => 'transfer_pemasok'],", 'Menu Transfer Pemasok');
$ok &= sisip('app/Http/Controllers/Web/CashBank/CashDocumentController.php', "'rekening_tujuan_pemasok'", "'no_faktur_pajak' => 'nomor faktur pajak',",
    "        'bank_account_id' => 'rekening bank', 'rekening_tujuan_pemasok' => 'rekening tujuan pemasok',", 'Label galat formulir');

echo $ok ? "\nSelesai. Jalankan: php artisan optimize:clear && php artisan route:list --path=transfer-pemasok\n" : "\nAda langkah yang perlu tindakan manual (lihat [PERHATIAN]/[GAGAL]).\n";
