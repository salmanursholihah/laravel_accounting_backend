<?php
/**
 * Pasang 2 patch Batch 4 yang terlewat: (1) require routes/web/batch23.php di panel.php, (2) tombol PDF/Excel di view laporan.
 * Jalankan dari akar proyek: php pasang_batch_4_manual.php   (aman dijalankan berulang)
 */
$root = __DIR__;
$ok = true;
$tulis = function (string $rel, callable $ubah) use ($root, &$ok) {
    $p = $root . '/' . $rel;
    if (! is_file($p)) { echo "GAGAL: berkas tidak ada: $rel\n"; $ok = false; return; }
    $isi = file_get_contents($p);
    $baru = $ubah($isi);
    if ($baru === null) { echo "GAGAL: anchor tidak cocok: $rel\n"; $ok = false; return; }
    if ($baru === $isi) { echo "SUDAH: $rel\n"; return; }
    copy($p, $p . '.bak-batch-4');
    file_put_contents($p, $baru);
    echo "OK: $rel\n";
};

// 1. route
$tulis('routes/web/panel.php', function ($s) {
    if (str_contains($s, "batch23.php")) return $s;
    $n = preg_replace("~(require __DIR__ \. '/batch22\.php';)(\r?\n)~", "$1$2            // B23 (Batch 4): ekspor PDF dan Excel laporan$2            require __DIR__ . '/batch23.php';$2", $s, 1, $c);
    return $c ? $n : null;
});

// 2. tombol di view
$tombol = '<button type="button" class="btn btn-sm" onclick="window.print()">Cetak</button>';
$peta = [
    'balance-sheet' => "'neraca'",
    'income-statement' => "'laba-rugi'",
    'trial-balance' => "'neraca-saldo'",
    'general-ledger' => "'buku-besar'",
    'cash-flow' => "'arus-kas'",
    'aging' => "(\$sisi === 'piutang' ? 'umur-piutang' : 'umur-utang')",
];
foreach ($peta as $view => $slug) {
    $tulis("resources/views/pages/reports/$view.blade.php", function ($s) use ($tombol, $slug) {
        if (str_contains($s, '_export_buttons')) return $s;
        $inc = "@include('pages.reports._export_buttons', ['slug' => $slug])";
        return str_contains($s, $tombol) ? str_replace($tombol, $inc . $tombol, $s) : null;
    });
}
// Histori Akun belum punya tombol Cetak: tambahkan area aksi.
$tulis('resources/views/pages/reports/account-history.blade.php', function ($s) {
    if (str_contains($s, '_export_buttons')) return $s;
    $a = '<div class="head"><h2>Histori Akun</h2></div>';
    $b = '<div class="head"><h2>Histori Akun</h2><div class="actions no-print">@include(\'pages.reports._export_buttons\', [\'slug\' => \'histori-akun\'])</div></div>';
    return str_contains($s, $a) ? str_replace($a, $b, $s) : null;
});

echo $ok ? "\nSelesai. Jalankan: php artisan view:clear; php artisan route:clear\n" : "\nAda yang GAGAL, kirim baris GAGAL di atas.\n";
