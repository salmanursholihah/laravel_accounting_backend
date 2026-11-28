<?php

/**
 * Pemasang Batch 18. Jalankan dari root proyek: php pasang_batch18.php
 * Aman dijalankan berulang. Yang dilakukan:
 *  1. routes/web/panel.php  : require routes/web/batch18.php (sesudah require batch17.php)
 *  2. routes/api.php        : require routes/api/batch18.php
 *  3. app/Support/Web/Navigation.php : tiga menu baru (VA, Check In, e-Commerce) dan membuang baris menu ganda
 * Cetakan: [OK] = diubah, [SUDAH] = sudah terpasang, [PERHATIAN] = perlu tindakan manual (kirim teksnya).
 */

$root = getcwd();
$out = static function (string $tag, string $msg): void {
    echo "[{$tag}] {$msg}\n";
};

$read = static function (string $path) use ($out): ?array {
    if (! is_file($path)) {
        $out('PERHATIAN', "berkas tidak ditemukan: {$path} (jalankan dari root proyek)");

        return null;
    }
    $c = (string) file_get_contents($path);

    return [$c, str_contains($c, "\r\n") ? "\r\n" : "\n"];
};

// ---------------------------------------------------------------- 1. panel.php
$p = $root . '/routes/web/panel.php';
if ($r = $read($p)) {
    [$c, $eol] = $r;
    if (str_contains($c, "batch18.php")) {
        $out('SUDAH', 'panel.php sudah memuat batch18.php');
    } elseif (preg_match('/^([ \t]*)require __DIR__ \. \'\/batch17\.php\';[ \t]*\r?$/m', $c, $m, PREG_OFFSET_CAPTURE)) {
        $line = $m[0][0];
        $ins = $line . $eol . $eol . $m[1][0] . "// B18: Virtual Account/QRIS, Check In, e-Commerce toko sendiri" . $eol . $m[1][0] . "require __DIR__ . '/batch18.php';";
        $c = substr_replace($c, $ins, $m[0][1], strlen($line));
        file_put_contents($p, $c);
        $out('OK', 'panel.php: require batch18.php ditambahkan sesudah batch17.php');
    } else {
        $out('PERHATIAN', "baris require batch17.php tidak ditemukan di panel.php. Tambahkan manual di dalam grup company.web (sebelum penutup grup): require __DIR__ . '/batch18.php';");
    }
}

// ---------------------------------------------------------------- 2. routes/api.php
$p = $root . '/routes/api.php';
if ($r = $read($p)) {
    [$c, $eol] = $r;
    if (str_contains($c, 'batch18.php')) {
        $out('SUDAH', 'routes/api.php sudah memuat batch18.php');
    } elseif (preg_match('/^require __DIR__\.\'\/api\/integration\.php\';[ \t]*\r?$/m', $c, $m, PREG_OFFSET_CAPTURE)) {
        $c = substr_replace($c, $m[0][0] . $eol . "require __DIR__.'/api/batch18.php';", $m[0][1], strlen($m[0][0]));
        file_put_contents($p, $c);
        $out('OK', 'routes/api.php: require api/batch18.php ditambahkan');
    } else {
        file_put_contents($p, rtrim($c) . $eol . "require __DIR__.'/api/batch18.php';" . $eol);
        $out('OK', 'routes/api.php: require api/batch18.php ditambahkan di akhir berkas');
    }
}

// ---------------------------------------------------------------- 3. Navigation.php
$p = $root . '/app/Support/Web/Navigation.php';
if ($r = $read($p)) {
    [$c, $eol] = $r;
    $lines = preg_split('/\r\n|\n/', $c);
    $seen = [];
    $kept = [];
    $dup = 0;
    foreach ($lines as $l) {
        if (preg_match("/^\s*\['label' => '.*'fitur' => .*\],\s*$/", $l)) {
            $key = trim($l);
            if (isset($seen[$key])) {
                $dup++;
                continue;
            }
            $seen[$key] = true;
        }
        $kept[] = $l;
    }
    $changed = $dup > 0;

    $baru = [
        ['SmartLink Virtual Account', 'web.cashbank.va.index', 'web.cashbank.va.*', 'smartlink_virtual_account'],
        ['Check In', 'web.sales.check-ins.index', 'web.sales.check-ins.*', 'check_in'],
        ['SmartLink e-Commerce', 'web.sales.ecommerce.index', 'web.sales.ecommerce.*', 'smartlink_e_commerce'],
    ];
    $text = implode("\n", $kept);
    $add = [];
    foreach ($baru as [$label, $route, $match, $fitur]) {
        if (! str_contains($text, "'{$route}'")) {
            $add[] = "            ['label' => '{$label}', 'route' => '{$route}', 'match' => '{$match}', 'fitur' => '{$fitur}'],";
        }
    }
    if ($add) {
        $idx = null;
        foreach ($kept as $i => $l) {
            if (str_contains($l, "'label' => 'Daftar Laporan'")) {
                $idx = $i;
                break;
            }
        }
        if ($idx === null) {
            $out('PERHATIAN', "baris 'Daftar Laporan' tidak ditemukan di Navigation.php. Tambahkan manual sebelum penutup array \$all:\n" . implode("\n", $add));
        } else {
            array_splice($kept, $idx, 0, $add);
            $changed = true;
        }
    }
    if ($changed) {
        file_put_contents($p, implode($eol, $kept));
        $out('OK', 'Navigation.php: ' . count($add) . " menu ditambahkan, {$dup} baris ganda dibuang");
    } else {
        $out('SUDAH', 'Navigation.php sudah lengkap dan tanpa baris ganda');
    }
}

echo "\nSelesai. Berikutnya: php artisan migrate && php artisan optimize:clear\n";
