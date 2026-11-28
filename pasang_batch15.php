<?php
/**
 * Batch 15: pasang rute + menu Desain Cetakan, rute + menu + tautan laporan Pemenuhan Pesanan,
 * dan hapus blok rute e-Payment ganda. Aman dijalankan ulang.
 * Jalankan dari root proyek:  php pasang_batch15.php
 */
$root = getcwd();
$ok = true;

function baca(string $p): ?string { return is_file($p) ? file_get_contents($p) : null; }
function tulis(string $p, string $c): void { file_put_contents($p, $c); }
function lapor(string $s, string $m): void { echo "[$s] $m\n"; }

/* ---- 1. routes/web/panel.php ---- */
$panel = "$root/routes/web/panel.php";
$c = baca($panel);
if ($c === null) { lapor('GAGAL', 'routes/web/panel.php tidak ditemukan. Jalankan dari root proyek.'); exit(1); }
$nl = str_contains($c, "\r\n") ? "\r\n" : "\n";
$c = str_replace("\r\n", "\n", $c);
$berubah = false;

// a. hapus blok e-Payment ganda (sisakan yang pertama)
$pola = "/\n[ \t]*Route::prefix\('kas-bank\/e-payment'\)->name\('cashbank\.epayment\.'\)->group\(function \(\) \{.*?\n[ \t]*\}\);\n/s";
if (preg_match_all($pola, $c, $m, PREG_OFFSET_CAPTURE) && count($m[0]) > 1) {
    for ($i = count($m[0]) - 1; $i >= 1; $i--) {
        $c = substr($c, 0, $m[0][$i][1]) . "\n" . substr($c, $m[0][$i][1] + strlen($m[0][$i][0]));
    }
    lapor('OK', 'Blok rute e-Payment ganda dihapus (' . (count($m[0]) - 1) . ' salinan).');
    $berubah = true;
} else {
    lapor('SUDAH', 'Tidak ada blok e-Payment ganda.');
}

// b. rute baru, disisipkan sebelum komentar "Batch laporan"
$blok = <<<'PHP'
            // Batch 15: Desain Cetakan (Pengaturan) dan Pemenuhan Pesanan (Persediaan, hanya baca).
            Route::prefix('pengaturan/desain-cetakan')->name('settings.print-templates.')->group(function () {
                $c = \App\Http\Controllers\Web\Settings\PrintTemplateController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:desain_cetakan,view')->name('index');
                Route::get('baru', [$c, 'create'])->middleware('feature.web:desain_cetakan,create')->name('create');
                Route::post('/', [$c, 'store'])->middleware('feature.web:desain_cetakan,create')->name('store');
                Route::get('{id}/ubah', [$c, 'edit'])->whereNumber('id')->middleware('feature.web:desain_cetakan,update')->name('edit');
                Route::put('{id}', [$c, 'update'])->whereNumber('id')->middleware('feature.web:desain_cetakan,update')->name('update');
                Route::delete('{id}', [$c, 'destroy'])->whereNumber('id')->middleware('feature.web:desain_cetakan,delete')->name('destroy');
            });
            Route::get('persediaan/pemenuhan-pesanan', [\App\Http\Controllers\Web\Stock\OrderFulfillmentController::class, 'index'])
                ->middleware('feature.web:pemenuhan_pesanan,view')->name('stock.fulfillment.index');

PHP;
if (str_contains($c, "'settings.print-templates.'")) {
    lapor('SUDAH', 'Rute Desain Cetakan dan Pemenuhan Pesanan sudah ada.');
} else {
    $penanda = '            // Batch laporan (hanya baca)';
    $pos = strpos($c, $penanda);
    if ($pos === false) {
        file_put_contents("$root/batch15_rute_manual.txt", $blok);
        lapor('PERHATIAN', 'Penanda "Batch laporan" tidak ditemukan. Blok rute ditulis ke batch15_rute_manual.txt; tempel manual sebelum baris "});" penutup grup panel.');
        $ok = false;
    } else {
        $c = substr($c, 0, $pos) . $blok . "\n" . substr($c, $pos);
        lapor('OK', 'Rute Desain Cetakan dan Pemenuhan Pesanan ditambahkan.');
        $berubah = true;
    }
}
if ($berubah) { tulis($panel, str_replace("\n", $nl, $c)); }

/* ---- 2. Navigation.php ---- */
$navP = "$root/app/Support/Web/Navigation.php";
$n = baca($navP);
if ($n === null) { lapor('GAGAL', 'Navigation.php tidak ditemukan.'); exit(1); }
$nnl = str_contains($n, "\r\n") ? "\r\n" : "\n";
$n = str_replace("\r\n", "\n", $n);
$nb = false;
$tambah = [
    ["'label' => 'Desain Cetakan'", "            ['label' => 'Desain Cetakan', 'route' => 'web.settings.print-templates.index', 'match' => 'web.settings.print-templates.*', 'fitur' => 'desain_cetakan'],", "'label' => 'Preferensi'"],
    ["'label' => 'Pemenuhan Pesanan'", "            ['label' => 'Pemenuhan Pesanan', 'route' => 'web.stock.fulfillment.index', 'match' => 'web.stock.fulfillment.*', 'fitur' => 'pemenuhan_pesanan'],", "'label' => 'Barang Stok Minimum'"],
];
foreach ($tambah as [$cek, $baris, $setelah]) {
    if (str_contains($n, $cek)) { lapor('SUDAH', "Menu $cek sudah ada."); continue; }
    $lines = explode("\n", $n); $out = []; $done = false;
    foreach ($lines as $ln) {
        $out[] = $ln;
        if (! $done && str_contains($ln, $setelah)) { $out[] = $baris; $done = true; }
    }
    if ($done) { $n = implode("\n", $out); $nb = true; lapor('OK', "Menu $cek ditambahkan."); }
    else { lapor('PERHATIAN', "Baris menu $setelah tidak ditemukan; tambahkan manual: $baris"); $ok = false; }
}
// buang menu ganda
$seen = []; $out = []; $dup = 0;
foreach (explode("\n", $n) as $ln) {
    if (preg_match("/'label' => '([^']+)', 'route' => '([^']+)'/", $ln, $mm)) {
        $k = $mm[1] . '|' . $mm[2];
        if (isset($seen[$k])) { $dup++; continue; }
        $seen[$k] = true;
    }
    $out[] = $ln;
}
if ($dup) { $n = implode("\n", $out); $nb = true; lapor('OK', "$dup baris menu ganda dihapus."); }
if ($nb) { tulis($navP, str_replace("\n", $nnl, $n)); }

/* ---- 3. Daftar Laporan ---- */
$rp = "$root/app/Http/Controllers/Web/Reports/ReportController.php";
$r = baca($rp);
if ($r === null) { lapor('PERHATIAN', 'ReportController.php tidak ditemukan; lewati tautan Daftar Laporan.'); }
elseif (str_contains($r, 'web.stock.fulfillment.index')) { lapor('SUDAH', 'Tautan Pemenuhan Pesanan di Daftar Laporan sudah ada.'); }
else {
    $rnl = str_contains($r, "\r\n") ? "\r\n" : "\n";
    $r = str_replace("\r\n", "\n", $r);
    $a = "            ['Persediaan', 'Barang Stok Minimum', 'Barang yang saldonya di bawah minimum.', 'web.stock.min-stock.index', 'barang_stok_minimum', 'view'],\n";
    if (str_contains($r, $a)) {
        $r = str_replace($a, $a . "            ['Persediaan', 'Pemenuhan Pesanan', 'Sisa pesanan penjualan dibandingkan dengan stok gudang.', 'web.stock.fulfillment.index', 'pemenuhan_pesanan', 'view'],\n", $r);
        tulis($rp, str_replace("\n", $rnl, $r));
        lapor('OK', 'Tautan Pemenuhan Pesanan ditambahkan ke Daftar Laporan.');
    } else { lapor('PERHATIAN', 'Baris Barang Stok Minimum di Daftar Laporan tidak ditemukan; lewati (tidak wajib).'); }
}

echo $ok ? "\nSelesai. Jalankan: php artisan optimize:clear && php artisan route:list --path=pemenuhan && php artisan route:list --path=desain-cetakan\n" : "\nAda langkah yang perlu tindakan manual (lihat [PERHATIAN]).\n";
