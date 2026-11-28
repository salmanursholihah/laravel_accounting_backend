<?php
// Jalankan dari root proyek:  php pasang_batch14.php
// Aman dijalankan berulang. Mencetak OK / SUDAH ADA / GAGAL untuk tiap langkah.
$root = __DIR__;
function rd($p) { return is_file($p) ? file_get_contents($p) : null; }
function out($s) { echo $s . PHP_EOL; }
$fail = 0;

// 0) routes/api/integration.php harus ada
if (!is_file("$root/routes/api/integration.php")) { out('[GAGAL] routes/api/integration.php tidak ada. Ekstrak zip ke root proyek dulu.'); $fail++; }
else out('[OK] routes/api/integration.php ada');

// 1) routes/api.php
$p = "$root/routes/api.php"; $c = rd($p);
if ($c === null) { out('[GAGAL] routes/api.php tidak ditemukan'); $fail++; }
elseif (strpos($c, "api/integration.php") !== false) out('[SUDAH ADA] api.php memuat integration');
else {
    $c = rtrim($c) . "\r\nrequire __DIR__.'/api/integration.php';\r\n";
    file_put_contents($p, $c); out('[OK] api.php: require integration ditambahkan di akhir');
}

// 2) routes/web/panel.php
$block = <<<'BLK'
            // SmartLink e-Payment (Midtrans): lihat daftar = penerimaan_penjualan, simpan konfigurasi = atur_integrasi (dicek juga di controller).
            Route::prefix('kas-bank/e-payment')->name('cashbank.epayment.')->group(function () {
                $c = \App\Http\Controllers\Web\CashBank\EPaymentController::class;
                Route::get('/', [$c, 'index'])->middleware('feature.web:penerimaan_penjualan,view')->name('index');
                Route::put('/', [$c, 'saveConfig'])->middleware('feature.web:atur_integrasi,update')->name('config');
                Route::post('{id}/sinkron', [$c, 'sync'])->whereNumber('id')->middleware('feature.web:penerimaan_penjualan,create')->name('sync');
            });


BLK;
$block = str_replace("\r\n", "\n", $block); $block = str_replace("\n", "\r\n", $block);
$p = "$root/routes/web/panel.php"; $c = rd($p);
if ($c === null) { out('[GAGAL] routes/web/panel.php tidak ditemukan'); $fail++; }
elseif (strpos($c, 'cashbank.epayment.') !== false) out('[SUDAH ADA] panel.php memuat e-payment');
else {
    $pos = false;
    foreach (['// Rekening Koran (wizard impor CSV)', "Route::prefix('kas-bank/rekening-koran')", "Route::prefix('kas-bank/rekonsiliasi')"] as $m) {
        $i = strpos($c, $m);
        if ($i !== false) { $pos = strrpos(substr($c, 0, $i), "\n") + 1; break; }
    }
    if ($pos === false) {
        file_put_contents("$root/epayment_routes_block.txt", $block);
        out('[GAGAL] panel.php: penanda tidak ditemukan. Tempel isi epayment_routes_block.txt secara manual di dalam grup rute panel yang berisi kas-bank/rekonsiliasi.'); $fail++;
    } else {
        file_put_contents($p, substr($c, 0, $pos) . $block . substr($c, $pos)); out('[OK] panel.php: blok rute e-payment ditambahkan');
    }
}

// 3) app/Support/Web/Navigation.php
$p = "$root/app/Support/Web/Navigation.php"; $c = rd($p);
$line = "            ['label' => 'SmartLink e-Payment', 'route' => 'web.cashbank.epayment.index', 'match' => 'web.cashbank.epayment.*', 'fitur' => 'penerimaan_penjualan'],";
if ($c === null) { out('[GAGAL] Navigation.php tidak ditemukan'); $fail++; }
elseif (strpos($c, 'SmartLink e-Payment') !== false) out('[SUDAH ADA] Navigation memuat e-Payment');
elseif (preg_match("/^[^\r\n]*'label' => 'Rekonsiliasi Bank'[^\r\n]*/m", $c, $m, PREG_OFFSET_CAPTURE)) {
    $end = $m[0][1] + strlen($m[0][0]);
    file_put_contents($p, substr($c, 0, $end) . "\r\n" . $line . substr($c, $end)); out('[OK] Navigation: menu ditambahkan setelah Rekonsiliasi Bank');
} else { out('[GAGAL] Navigation: baris Rekonsiliasi Bank tidak ditemukan. Tambahkan manual: ' . trim($line)); $fail++; }

// 4) peringatan provider ganda
$p = "$root/config/app.php"; $c = rd($p);
if ($c !== null && preg_match('/^[^\/\r\n]*IntegrationServiceProvider::class/m', $c))
    out('[PERHATIAN] IntegrationServiceProvider terdaftar di config/app.php. Beri komentar (//) pada baris itu agar rute tidak dimuat dua kali.');

out($fail ? "SELESAI dengan $fail kegagalan. Kirim teks di atas ke saya." : 'SELESAI. Sekarang jalankan: php artisan optimize:clear && php artisan route:list --path=e-payment');
