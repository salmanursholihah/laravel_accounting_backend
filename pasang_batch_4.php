<?php

/**
 * Pasang Batch 4: ekspor PDF/Excel laporan + tautan Jurnal ke dokumen sumber.
 * Jalankan dari akar proyek (folder berisi artisan):  php pasang_batch_4.php
 *
 * - File baru sudah ada karena zip diekstrak ke akar proyek. Skrip ini hanya menyunting file yang sudah ada.
 * - Aman dijalankan ulang (bagian yang sudah terpasang dilewati).
 * - Semua anchor dicek dulu. Bila anchor WAJIB tidak cocok, tidak ada file yang diubah.
 * - Cadangan: <file>.bak-batch-4. Pembatalan: salin balik cadangan, hapus require batch23 di panel.php.
 */

$root = __DIR__;
chdir($root);
$gagal = [];
$info = [];

function out(string $s): void { echo $s . PHP_EOL; }

// ---- 1. Prasyarat -------------------------------------------------------------------------------------------------
if (! is_file("$root/artisan")) {
    out('GAGAL: jalankan skrip ini dari akar proyek Laravel (folder yang berisi artisan).');
    exit(1);
}
foreach ([
    'app/Support/Web/Reports/ReportTableParser.php', 'app/Support/Web/Reports/ReportExporter.php',
    'app/Support/Web/SourceDocumentLink.php', 'app/Http/Controllers/Web/Reports/ReportExportController.php',
    'routes/web/batch23.php', 'resources/views/pages/reports/_export_buttons.blade.php', 'resources/views/pages/reports/export-pdf.blade.php',
] as $f) {
    if (! is_file("$root/$f")) { $gagal[] = "File baru belum ada: $f (zip belum diekstrak ke akar proyek?)"; }
}
foreach (['dompdf/dompdf' => 'DomPDF', 'phpoffice/phpspreadsheet' => 'PhpSpreadsheet'] as $pkg => $nama) {
    if (! is_dir("$root/vendor/$pkg")) { $gagal[] = "Paket $nama belum terpasang. Jalankan dulu: composer require dompdf/dompdf phpoffice/phpspreadsheet"; }
}
foreach (['gd', 'zip', 'mbstring', 'dom', 'xml'] as $ext) {
    if (! extension_loaded($ext)) { $info[] = "Peringatan: ekstensi PHP '$ext' tidak aktif di PHP CLI ini. PhpSpreadsheet/DomPDF membutuhkannya (cek juga php.ini yang dipakai web server)."; }
}
if ($gagal) {
    foreach ($gagal as $g) { out('GAGAL: ' . $g); }
    out('Tidak ada file yang diubah.');
    exit(1);
}

// ---- 2. Rencana penyuntingan --------------------------------------------------------------------------------------
$rencana = []; // [path, wajib(bool), callable(string $txt): ?string]  (null = anchor tidak cocok)

$rencana[] = ['routes/web/panel.php', true, function (string $t): ?string {
    if (str_contains($t, "batch23.php")) { return $t; }
    if (preg_match('/^([ \t]*)require __DIR__ \. \'\/batch22\.php\';[ \t]*$/m', $t, $m, PREG_OFFSET_CAPTURE)) {
        $pos = $m[0][1] + strlen($m[0][0]); $ind = $m[1][0];
    } elseif (preg_match_all('/^([ \t]*)require __DIR__ \. \'\/batch\d+\.php\';[ \t]*$/m', $t, $all, PREG_OFFSET_CAPTURE) && $all[0]) {
        $last = end($all[0]); $pos = $last[1] + strlen($last[0]); $ind = $all[1][count($all[1]) - 1][0];
    } else {
        return null;
    }

    return substr($t, 0, $pos) . "\n{$ind}// B23 (Batch 4): ekspor PDF/Excel laporan\n{$ind}require __DIR__ . '/batch23.php';" . substr($t, $pos);
}];

$tombol = '/(<button type="button" class="btn btn-sm" onclick="window\.print\(\)">Cetak<\/button>)/';
foreach ([
    'balance-sheet' => "'neraca'", 'income-statement' => "'laba-rugi'", 'trial-balance' => "'neraca-saldo'",
    'general-ledger' => "'buku-besar'", 'cash-flow' => "'arus-kas'",
    'aging' => "\$sisi === 'piutang' ? 'umur-piutang' : 'umur-utang'",
] as $view => $slugExpr) {
    $rencana[] = ["resources/views/pages/reports/$view.blade.php", false, function (string $t) use ($tombol, $slugExpr): ?string {
        if (str_contains($t, '_export_buttons')) { return $t; }
        $n = 0;
        $r = preg_replace($tombol, "$1\n        @include('pages.reports._export_buttons', ['slug' => $slugExpr])", $t, 1, $n);

        return $n === 1 ? $r : null;
    }];
}

$rencana[] = ['resources/views/pages/reports/account-history.blade.php', false, function (string $t): ?string {
    if (str_contains($t, '_export_buttons')) { return $t; }
    $a = '<div class="head"><h2>Histori Akun</h2></div>';
    if (! str_contains($t, $a)) { return null; }

    return str_replace($a, "<div class=\"head\"><h2>Histori Akun</h2>@if (! empty(\$data))<div class=\"actions no-print\">@include('pages.reports._export_buttons', ['slug' => 'histori-akun'])</div>@endif</div>", $t);
}];

$rencana[] = ['resources/views/pages/ledger/journals/show.blade.php', false, function (string $t): ?string {
    if (str_contains($t, 'SourceDocumentLink')) { return $t; }
    $a = '<div class="field"><span class="label">Memo</span><div>{{ $j->memo ?: \'—\' }}</div></div>';
    if (! str_contains($t, $a)) { return null; }
    $tambah = $a . "\n        @php \$src = \\App\\Support\\Web\\SourceDocumentLink::resolve(\$j->source_type ?? null, (int) (\$j->source_id ?? 0), auth()->user()); @endphp"
        . "\n        @if (\$src)<div class=\"field\"><span class=\"label\">Dokumen sumber</span><div>@if (\$src['url'])<a href=\"{{ \$src['url'] }}\">{{ \$src['label'] }}</a>@else{{ \$src['label'] }}@endif</div></div>@endif";

    return str_replace($a, $tambah, $t);
}];

// ---- 3. Hitung semua dulu, tulis kemudian -------------------------------------------------------------------------
$tulis = []; // path => [raw baru, raw lama]
$terpasang = [];
foreach ($rencana as [$path, $wajib, $fn]) {
    $abs = "$root/$path";
    if (! is_file($abs)) {
        if ($wajib) { $gagal[] = "File wajib tidak ditemukan: $path"; } else { $info[] = "Dilewati (file tidak ada): $path"; }
        continue;
    }
    $raw = (string) file_get_contents($abs);
    $crlf = str_contains($raw, "\r\n");
    $lf = $crlf ? str_replace("\r\n", "\n", $raw) : $raw;
    $baru = $fn($lf);
    if ($baru === null) {
        if ($wajib) { $gagal[] = "anchor tidak cocok di $path"; } else { $info[] = "Dilewati (anchor tidak cocok, tampilan tombol/tautan belum terpasang): $path"; }
        continue;
    }
    if ($baru === $lf) { $terpasang[] = $path; continue; }
    $tulis[$path] = [$crlf ? str_replace("\n", "\r\n", $baru) : $baru, $raw];
}
if ($gagal) {
    foreach ($gagal as $g) { out('GAGAL: ' . $g); }
    out('Tidak ada file yang diubah. Kirim pesan GAGAL di atas ke Claude.');
    exit(1);
}

foreach ($tulis as $path => [$baru, $lama]) {
    $abs = "$root/$path";
    if (! is_file("$abs.bak-batch-4")) { file_put_contents("$abs.bak-batch-4", $lama); }
    file_put_contents($abs, $baru);
    out("Dipatch: $path");
}
foreach ($terpasang as $p) { out("Sudah terpasang: $p"); }
foreach ($info as $i) { out($i); }

out('');
out('Selesai. Langkah berikutnya:');
out('  php artisan view:clear && php artisan route:clear');
out('  php artisan test --filter=ReportExportWebTest');
exit(0);
