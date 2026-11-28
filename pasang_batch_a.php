<?php

/**
 * Pasang Batch A: menambah SATU baris require ke routes/web/panel.php (idempoten, tidak menghapus apa pun).
 * Jalankan dari root proyek:  php pasang_batch_a.php
 */
$file = __DIR__ . '/routes/web/panel.php';
if (! is_file($file)) {
    fwrite(STDERR, "routes/web/panel.php tidak ditemukan. Jalankan dari root proyek.\n");
    exit(1);
}
$src = file_get_contents($file);
if (str_contains($src, "batch21.php")) {
    echo "Sudah terpasang (batch21.php sudah di-require).\n";
    exit(0);
}
$jangkar = "require __DIR__ . '/batch20.php';";
if (! str_contains($src, $jangkar)) {
    fwrite(STDERR, "Baris batch20 tidak ditemukan. Tambahkan manual di dalam grup company.web, sesudah require lain:\n    require __DIR__ . '/batch21.php';\n");
    exit(1);
}
$baru = $jangkar . "\n\n            // B21 (Batch A): laporan keuangan, umur piutang/utang, kartu stok\n            require __DIR__ . '/batch21.php';";
file_put_contents($file . '.bak-batch-a', $src);
file_put_contents($file, str_replace($jangkar, $baru, $src));
echo "Terpasang. Cadangan: routes/web/panel.php.bak-batch-a\n";
