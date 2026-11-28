<?php

/**
 * Pasang batch 17. Jalankan dari root proyek: php pasang_batch17.php
 * Langkah: (1) require routes/web/batch17.php di grup panel, (2) menu baru di Navigation.php, (3) buang baris menu ganda (label sama).
 * Aman dijalankan ulang. Mencetak [OK], [SUDAH], atau [PERHATIAN].
 */

$root = __DIR__;

// 1. Rute
$panel = $root . '/routes/web/panel.php';
$s = is_file($panel) ? file_get_contents($panel) : null;
if ($s === null) {
    echo "[PERHATIAN] routes/web/panel.php tidak ditemukan. Jalankan dari root proyek.\n";
} elseif (str_contains($s, 'batch17.php')) {
    echo "[SUDAH] rute batch17 sudah dimuat di panel.php\n";
} else {
    $eolPanel = str_contains($s, "\r\n") ? "\r\n" : "\n";
    $s = str_replace("\r\n", "\n", $s);
    $anchor = "\n        });\n    });\n});";
    $pos = strrpos($s, $anchor);
    if ($pos === false) {
        echo "[PERHATIAN] penutup grup panel tidak ditemukan. Tambahkan manual di dalam grup company.web: require __DIR__ . '/batch17.php';\n";
    } else {
        $s = substr($s, 0, $pos) . "\n\n            // B17: anggaran, favorit, kategori aset pajak, email faktur pajak\n            require __DIR__ . '/batch17.php';" . substr($s, $pos);
        file_put_contents($panel, str_replace("\n", $eolPanel, $s));
        echo "[OK] require batch17.php dipasang di routes/web/panel.php\n";
    }
}

// 2 dan 3. Menu
$nav = $root . '/app/Support/Web/Navigation.php';
$n = is_file($nav) ? file_get_contents($nav) : null;
if ($n === null) {
    echo "[PERHATIAN] app/Support/Web/Navigation.php tidak ditemukan.\n";
} else {
    $eol = str_contains($n, "\r\n") ? "\r\n" : "\n";
    $lines = explode("\n", str_replace("\r\n", "\n", $n));

    $baru = [
        ['Anggaran', 'web.ledger.budgets.index', 'web.ledger.budgets.*', 'anggaran'],
        ['Monitor Anggaran', 'web.ledger.budget-monitor', 'web.ledger.budget-monitor', 'monitor_anggaran'],
        ['Transfer Anggaran', 'web.ledger.budget-transfers.index', 'web.ledger.budget-transfers.*', 'transfer_anggaran'],
        ['Transaksi Favorit', 'web.company.favorites.index', 'web.company.favorites.*', 'transaksi_favorit'],
        ['Kategori Aset Tetap Pajak', 'web.tax.asset-categories.index', 'web.tax.asset-categories.*', 'kategori_aset_tetap_pajak'],
        ['Email Faktur Pajak', 'web.tax.invoice-emails.index', 'web.tax.invoice-emails.*', 'email_faktur_pajak'],
    ];
    $ada = fn (string $label) => (bool) array_filter($lines, fn ($l) => str_contains($l, "'label' => '{$label}'"));
    $tambah = [];
    foreach ($baru as [$label, $route, $match, $fitur]) {
        if (! $ada($label)) {
            $tambah[] = "            ['label' => '{$label}', 'route' => '{$route}', 'match' => '{$match}', 'fitur' => '{$fitur}'],";
        }
    }
    $out = [];
    $disisipkan = false;
    foreach ($lines as $l) {
        if (! $disisipkan && $tambah !== [] && str_contains($l, "'label' => 'Daftar Laporan'")) {
            array_push($out, ...$tambah);
            $disisipkan = true;
        }
        $out[] = $l;
    }
    if ($tambah !== [] && ! $disisipkan) {
        echo "[PERHATIAN] baris 'Daftar Laporan' tidak ditemukan di Navigation.php; tambahkan menu B17 manual.\n";
        $out = $lines;
    } elseif ($tambah !== []) {
        echo '[OK] ' . count($tambah) . " menu B17 ditambahkan\n";
    } else {
        echo "[SUDAH] menu B17 sudah ada\n";
    }

    // Buang baris menu dengan label ganda (sisakan kemunculan pertama).
    $seen = [];
    $bersih = [];
    $dibuang = [];
    foreach ($out as $l) {
        if (preg_match("/^\s*\['label' => '([^']+)'/", $l, $m)) {
            if (isset($seen[$m[1]])) {
                $dibuang[] = $m[1];
                continue;
            }
            $seen[$m[1]] = true;
        }
        $bersih[] = $l;
    }
    if ($dibuang !== []) {
        echo '[OK] menu ganda dibuang: ' . implode(', ', $dibuang) . "\n";
    } else {
        echo "[SUDAH] tidak ada menu ganda\n";
    }
    $hasil = implode($eol, $bersih);
    if ($hasil !== $n) {
        file_put_contents($nav, $hasil);
    }
}

echo "\nSelanjutnya: php artisan migrate && php artisan optimize:clear\n";
