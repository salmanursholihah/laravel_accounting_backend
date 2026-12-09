<?php
/**
 * Bersihkan-Rute.php: hapus berkas di routes/ yang TIDAK dimuat siapa pun.
 *
 * Cara kerja
 *  1. Titik masuk = semua 'routes/....php' yang disebut di app/Providers/*.php dan bootstrap/app.php
 *     (+ console.php dan channels.php yang selalu dipertahankan).
 *  2. Dari titik masuk itu, ikuti semua rantai require/group(...) sampai habis -> kumpulan berkas "hidup".
 *  3. Berkas lain di routes/ (kecuali README.md) = tidak terpakai.
 *
 * Pemakaian (dari root proyek):
 *   php Bersihkan-Rute.php           simulasi, tidak menghapus apa pun
 *   php Bersihkan-Rute.php --hapus   cadangkan -> hapus -> cek `route:list` identik; bila beda, otomatis dikembalikan
 */
$root = rtrim(str_replace('\\', '/', getcwd()), '/');
$hapus = in_array('--hapus', $argv, true);
if (!is_file("$root/artisan") || !is_dir("$root/routes")) { fwrite(STDERR, "Jalankan dari root proyek (artisan/routes tidak ditemukan).\n"); exit(1); }

function norm(string $p): string {
    $p = str_replace('\\', '/', $p); $out = [];
    foreach (explode('/', $p) as $i => $s) { if ($s === '.' || ($s === '' && $i > 0)) continue; if ($s === '..') { array_pop($out); continue; } $out[] = $s; }
    return implode('/', $out);
}
function run(string $cmd, string &$out): int {
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($p)) return -1;
    $out = stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
    return proc_close($p);
}
function allFiles(string $dir): array {
    $r = []; $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) if ($f->isFile()) $r[] = norm($f->getPathname());
    sort($r); return $r;
}

// 1) titik masuk dari provider
$sumber = array_merge(glob("$root/app/Providers/*.php") ?: [], is_file("$root/bootstrap/app.php") ? ["$root/bootstrap/app.php"] : []);
$entri = [];
foreach ($sumber as $f) {
    if (preg_match_all('~routes/[A-Za-z0-9_\-./]+\.php~', file_get_contents($f), $m)) foreach ($m[0] as $x) if (is_file("$root/$x")) $entri[] = "$root/$x";
}
foreach (['routes/console.php', 'routes/channels.php'] as $x) if (is_file("$root/$x")) $entri[] = "$root/$x";
$entri = array_values(array_unique(array_map('norm', $entri)));
if (count($entri) < 3) { fwrite(STDERR, "Titik masuk rute tidak bisa ditentukan dari app/Providers. Berhenti.\n"); exit(1); }

// 2) ikuti rantai require/group
$hidup = []; $antri = $entri; $peringatan = [];
while ($antri) {
    $f = array_shift($antri);
    if (isset($hidup[$f])) continue;
    $hidup[$f] = true;
    $isi = file_get_contents($f);
    if (preg_match('~\b(glob|scandir|DirectoryIterator|Finder)\s*[(:]~', $isi)) $peringatan[] = substr($f, strlen($root) + 1);
    if (preg_match_all('~[\'"]([^\'"\n]+\.php)[\'"]~', $isi, $m)) {
        foreach ($m[1] as $lit) {
            $lit = str_replace('\\', '/', $lit);
            foreach ([norm("$root/$lit"), norm(dirname($f) . '/' . ltrim($lit, '/'))] as $c) {
                if (is_file($c) && str_starts_with($c, "$root/routes/")) $antri[] = $c;
            }
        }
    }
}
if ($peringatan) { fwrite(STDERR, "BERHENTI: berkas hidup ini memuat rute secara dinamis (glob/scandir), tidak aman dianalisis:\n  - " . implode("\n  - ", $peringatan) . "\n"); exit(1); }

// 3) kandidat mati
$mati = [];
foreach (allFiles("$root/routes") as $f) {
    $rel = substr($f, strlen($root) + 1);
    if ($rel === 'routes/README.md' || isset($hidup[$f])) continue;
    $mati[] = $f;
}
echo "Titik masuk (dari provider):\n"; foreach ($entri as $e) echo "  " . substr($e, strlen($root) + 1) . "\n";
echo "\nBerkas rute yang DIMUAT: " . count($hidup) . "\n";
echo "Berkas TIDAK terpakai: " . count($mati) . "\n";
foreach ($mati as $f) echo "  - " . substr($f, strlen($root) + 1) . "\n";
if (!$mati) { echo "\nTidak ada yang perlu dibersihkan.\n"; exit(0); }
if (!$hapus) { echo "\nSimulasi saja. Jalankan dengan --hapus untuk menghapus (dengan cadangan dan verifikasi).\n"; exit(0); }

// 4) baseline -> cadangan -> hapus -> verifikasi
$php = escapeshellarg(PHP_BINARY); $o = ''; $sebelum = ''; $sesudah = '';
run("$php artisan route:clear", $o);
$kode = run("$php artisan route:list --json", $sebelum);
if ($kode !== 0 || strlen(trim($sebelum)) < 10) { fwrite(STDERR, "route:list gagal SEBELUM menghapus. Tidak ada yang diubah.\n"); exit(1); }
$cad = "$root/storage/app/cadangan-rute-" . date('Ymd-His');
foreach ($mati as $f) { $t = $cad . '/' . substr($f, strlen($root) + 1); @mkdir(dirname($t), 0777, true); copy($f, $t); }
foreach ($mati as $f) unlink($f);
$dirs = array_filter(glob("$root/routes/*", GLOB_ONLYDIR) ?: []);
$semua = []; $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/routes", FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it as $f) if ($f->isDir()) $semua[] = $f->getPathname();
foreach ($semua as $d) @rmdir($d);   // hanya yang kosong
run("$php artisan route:clear", $o);
$kode = run("$php artisan route:list --json", $sesudah);
if ($kode !== 0 || $sesudah !== $sebelum) {
    foreach ($mati as $f) { @mkdir(dirname($f), 0777, true); copy($cad . '/' . substr($f, strlen($root) + 1), $f); }
    run("$php artisan route:clear", $o);
    fwrite(STDERR, "GAGAL: daftar rute berubah setelah penghapusan. Semua berkas SUDAH DIKEMBALIKAN.\n");
    exit(1);
}
echo "\nSELESAI. Daftar rute identik sebelum dan sesudah (" . strlen($sebelum) . " byte JSON).\n";
echo "Cadangan: " . substr($cad, strlen($root) + 1) . "  (boleh dihapus bila sudah yakin)\n";
