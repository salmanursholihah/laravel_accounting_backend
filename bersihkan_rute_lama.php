<?php

/**
 * Batch 6b: pindahkan berkas rute lama yang TIDAK dimuat ke storage/arsip_rute/ (dipindah, bukan dihapus).
 *
 * Sebuah berkas routes/<nama>.php dianggap sisa lama bila SEMUA ini benar:
 *  1. routes/api/<nama>.php ada (salinan yang dimuat), dan routes/api.php me-require-nya;
 *  2. tidak ada kode di app/, config/, bootstrap/, tests/, routes/ yang menyebut routes/<nama>.php,
 *     kecuali IntegrationServiceProvider yang sendirinya tidak terdaftar di config/app.php.
 *
 * Pemakaian (dari akar proyek):
 *   php bersihkan_rute_lama.php          -> hanya menampilkan rencana (tidak mengubah apa pun)
 *   php bersihkan_rute_lama.php --jalan  -> memindahkan berkas
 *   php bersihkan_rute_lama.php --balik  -> mengembalikan semuanya dari storage/arsip_rute/
 */

$root = __DIR__;
$mode = $argv[1] ?? '';
$arsip = "$root/storage/arsip_rute";

if ($mode === '--balik') {
    if (! is_dir($arsip)) {
        echo "Tidak ada arsip di storage/arsip_rute.\n";
        exit(0);
    }
    foreach (new DirectoryIterator($arsip) as $f) {
        if ($f->isDot() || ! $f->isFile()) {
            continue;
        }
        $nama = $f->getFilename();
        $tujuan = str_starts_with($nama, 'PROVIDER__')
            ? "$root/app/Providers/" . substr($nama, 10)
            : "$root/routes/$nama";
        rename($f->getPathname(), $tujuan);
        echo "DIKEMBALIKAN $nama\n";
    }
    exit(0);
}

$dry = $mode !== '--jalan';

function semuaPhp(string $dir): array
{
    if (! is_dir($dir)) {
        return [];
    }
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
            $out[] = $f->getPathname();
        }
    }

    return $out;
}

$konfigApp = is_file("$root/config/app.php") ? file_get_contents("$root/config/app.php") : '';
$apiPhp = is_file("$root/routes/api.php") ? file_get_contents("$root/routes/api.php") : '';
$provider = "$root/app/Providers/IntegrationServiceProvider.php";
$providerMati = is_file($provider) && ! str_contains($konfigApp, 'IntegrationServiceProvider');

$sumber = [];
foreach (['app', 'config', 'bootstrap', 'tests', 'routes'] as $d) {
    $sumber = array_merge($sumber, semuaPhp("$root/$d"));
}

$dilindungi = ['api', 'web', 'console', 'channels'];
$pindah = [];
$tinggal = [];

foreach (glob("$root/routes/*.php") as $path) {
    $nama = basename($path, '.php');
    if (in_array($nama, $dilindungi, true)) {
        continue;
    }
    if (! is_file("$root/routes/api/$nama.php")) {
        $tinggal[] = "$nama.php: tidak ada salinan di routes/api/, ditinggal";
        continue;
    }
    if (! str_contains($apiPhp, "/api/$nama.php")) {
        $tinggal[] = "$nama.php: routes/api.php tidak me-require api/$nama.php, ditinggal";
        continue;
    }

    $rujukan = [];
    foreach ($sumber as $s) {
        $rel = str_replace('\\', '/', substr($s, strlen($root) + 1));
        if (str_starts_with($rel, 'routes/api/')) {
            continue;
        }
        $isi = file_get_contents($s);
        if (preg_match('#routes/' . preg_quote($nama, '#') . '(\.php)?[\'"]#', $isi) || preg_match("#__DIR__\s*\.\s*'/" . preg_quote($nama, '#') . "\.php'#", $isi)) {
            if ($providerMati && $s === $provider) {
                continue;
            }
            if (str_starts_with($rel, 'routes/') && $rel === "routes/$nama.php") {
                continue;
            }
            $rujukan[] = $rel;
        }
    }
    if ($rujukan) {
        $tinggal[] = "$nama.php: masih disebut di " . implode(', ', array_unique($rujukan)) . ', ditinggal';
        continue;
    }
    $pindah[] = $path;
}

echo ($dry ? "RENCANA (belum ada yang diubah)\n" : "MEMINDAHKAN\n");
foreach ($pindah as $p) {
    echo '  pindah  routes/' . basename($p) . "\n";
}
if ($providerMati && $pindah) {
    echo "  pindah  app/Providers/IntegrationServiceProvider.php (tidak terdaftar di config/app.php)\n";
}
foreach ($tinggal as $t) {
    echo "  TINGGAL $t\n";
}
echo count($pindah) . " berkas rute lama dipindah, " . count($tinggal) . " ditinggal.\n";

if ($dry) {
    echo "\nUntuk menjalankan: php bersihkan_rute_lama.php --jalan\n";
    exit(0);
}

if (! is_dir($arsip) && ! mkdir($arsip, 0775, true)) {
    echo "GAGAL: tidak bisa membuat storage/arsip_rute\n";
    exit(1);
}
foreach ($pindah as $p) {
    rename($p, "$arsip/" . basename($p));
}
if ($providerMati && $pindah) {
    rename($provider, "$arsip/PROVIDER__IntegrationServiceProvider.php");
}
echo "\nSelesai. Cadangan ada di storage/arsip_rute/. Verifikasi: php artisan route:clear ; php artisan route:list --json (jumlahnya harus sama dengan sebelumnya).\n";
