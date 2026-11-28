<?php

/**
 * Memasang Batch B: menambah satu baris require batch22.php ke routes/web/panel.php (di dalam grup panel,
 * tepat setelah require batch21.php). Idempoten; membuat cadangan routes/web/panel.php.bak-batch-b.
 * Jalankan dari root proyek: php pasang_batch_b.php
 */
$file = __DIR__ . '/routes/web/panel.php';
if (! is_file($file)) {
    fwrite(STDERR, "routes/web/panel.php tidak ditemukan. Jalankan dari root proyek.\n");
    exit(1);
}

$isi = file_get_contents($file);
if (str_contains($isi, "batch22.php")) {
    echo "Sudah terpasang (batch22.php sudah di-require).\n";
    exit(0);
}

if (! preg_match("/^([ \\t]*)require __DIR__ \\. '\\/batch21\\.php';(\\r?\\n)/m", $isi, $m, PREG_OFFSET_CAPTURE)) {
    fwrite(STDERR, "Baris require batch21.php tidak ditemukan. Pasang Batch A dulu.\n");
    exit(1);
}

$indent = $m[1][0];
$eol = $m[2][0];
$akhir = $m[0][1] + strlen($m[0][0]);
$tambah = $eol . $indent . "// B22 (Batch B): Kotak Persetujuan" . $eol . $indent . "require __DIR__ . '/batch22.php';" . $eol;

copy($file, $file . '.bak-batch-b');
file_put_contents($file, substr($isi, 0, $akhir - strlen($eol)) . $eol . ltrim($tambah, "\r\n") . substr($isi, $akhir));

echo "Terpasang. Cadangan: routes/web/panel.php.bak-batch-b\n";
