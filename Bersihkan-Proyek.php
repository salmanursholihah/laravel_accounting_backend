<?php
/**
 * Bersihkan-Proyek.php: rapikan SELURUH folder proyek dengan aman.
 *
 * - Tidak pernah menghapus. Kandidat DIPINDAH ke  _arsip/<waktu>/  dengan struktur folder yang sama.
 * - Tidak pernah menyentuh kode inti: app, config, database, resources, routes, tests, public, vendor, storage,
 *   node_modules, .git, .env*, artisan, composer.*, package*.json, vite.config.js, phpunit.xml*, README.md.
 * - Folder 'sisa kiriman' (rab_kirim, batch_1_2_data, patches) hanya dipindah bila tidak dirujuk kode
 *   dan (untuk rab_kirim) semua berkas kode di dalamnya identik dengan versi di proyek.
 *
 *   php Bersihkan-Proyek.php                 simulasi (laporan saja)
 *   php Bersihkan-Proyek.php --arsip         pindahkan kandidat ke _arsip/
 *   php Bersihkan-Proyek.php --arsip --paksa-rab-kirim   ikut pindahkan rab_kirim walau ada berkas yang berbeda
 *                            (pakai HANYA bila Anda sudah memastikan isi rab_kirim lebih lama dari proyek)
 *   Opsi tambahan:  --docs  (docs/PASANG_*.md dan docs/PROMPT_LANJUT_*.md)
 *                   --fase  (Fase*.ps1 dan tools/fase3_extract.php, alat refactor)
 */
$root = rtrim(str_replace('\\', '/', getcwd()), '/');
$arsip = in_array('--arsip', $argv, true); $optDocs = in_array('--docs', $argv, true); $optFase = in_array('--fase', $argv, true); $paksaRab = in_array('--paksa-rab-kirim', $argv, true);
if (!is_file("$root/artisan") || !is_dir("$root/app")) { fwrite(STDERR, "Jalankan dari root proyek Laravel.\n"); exit(1); }

$DILINDUNGI_ROOT = ['artisan','composer.json','composer.lock','package.json','package-lock.json','vite.config.js','phpunit.xml','phpunit.xml.dist','README.md','.gitignore','.gitattributes','.editorconfig','.env','.env.example','.phpunit.result.cache','Capture-Baseline.ps1','PEMETAAN_SPA_KE_BLADE.md'];
$ROOT_POLA = ['*.zip'=>'arsip zip','pasang*'=>'skrip/catatan pemasang lama','terapkan_*'=>'skrip pemasang lama','bersihkan_*'=>'skrip pembersih lama',
  'Hapus-RuteLama.ps1'=>'alat sekali pakai (rute)','Bersihkan-Rute.php'=>'alat sekali pakai (rute)','hasil*.txt'=>'keluaran tes lama','gagal*.txt'=>'keluaran tes lama',
  'sebelum.json'=>'baseline lama','sesudah.json'=>'baseline lama','*.diff'=>'diff lama','*.patch'=>'patch lama','CATATAN_*.md'=>'catatan batch lama','README_BATCH*.md'=>'catatan batch lama'];
$BACKUP_POLA = ['*.bak','*.bak-*','*.orig','*.rej','*~','*.old','*.swp'];
$DIR_SCAN_BACKUP = ['app','config','database','resources','routes','tests','deploy','docs','tools'];

function fm(string $pola, string $nama): bool { return fnmatch($pola, $nama, FNM_CASEFOLD); }
function ukuran(int $b): string { return $b > 1048576 ? round($b/1048576,1).' MB' : ($b > 1024 ? round($b/1024).' KB' : $b.' B'); }
function berkasDalam(string $dir): array { $r=[]; if(!is_dir($dir)) return $r; $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir,FilesystemIterator::SKIP_DOTS)); foreach($it as $f) if($f->isFile()) $r[]=str_replace('\\','/',$f->getPathname()); sort($r); return $r; }

$kand = [];      // path absolut => [kategori, alasan]
$ditahan = [];   // laporan hal yang SENGAJA tidak dipindah
$tambah = function(string $p, string $kat, string $alasan) use (&$kand) { $kand[$p] = [$kat, $alasan]; };

// 1) berkas di root
foreach (scandir($root) as $n) {
    $p = "$root/$n"; if (!is_file($p) || in_array($n, $DILINDUNGI_ROOT, true)) continue;
    if (preg_match('~ \(\d+\)(\.[A-Za-z0-9]+)$~', $n)) { $tambah($p, 'Root', 'salinan unduhan ganda "(N)"'); continue; }
    if ($optFase && fm('Fase*.ps1', $n)) { $tambah($p, 'Alat refactor (--fase)', 'skrip Fase'); continue; }
    foreach ($ROOT_POLA as $pola => $alasan) if (fm($pola, $n)) { $tambah($p, 'Root', $alasan); break; }
}
// 2) berkas cadangan di dalam folder kode/dokumen
foreach (array_merge($DIR_SCAN_BACKUP) as $d) foreach (berkasDalam("$root/$d") as $f) {
    if (str_contains($f, '/docs/arsip/') || str_contains($f, '/_arsip/')) continue;
    foreach ($BACKUP_POLA as $pola) if (fm($pola, basename($f))) { $tambah($f, 'Cadangan', 'berkas cadangan/sementara'); break; }
}
// 3) folder sisa kiriman
function dirDirujuk(string $root, string $nama): array {
    $hit = [];
    foreach (['app','config','database','routes','resources','tests'] as $d) foreach (berkasDalam("$root/$d") as $f) {
        if (!preg_match('~\.(php|json|js|blade\.php|xml|md)$~', $f)) continue;
        if (strpos(file_get_contents($f), $nama) !== false) { $hit[] = substr($f, strlen($root)+1); if (count($hit) >= 3) return $hit; }
    }
    foreach (['composer.json','phpunit.xml','phpunit.xml.dist','package.json','vite.config.js'] as $f) if (is_file("$root/$f") && strpos(file_get_contents("$root/$f"), $nama) !== false) $hit[] = $f;
    return $hit;
}
foreach (['rab_kirim','batch_1_2_data','patches'] as $nama) {
    if (!is_dir("$root/$nama")) continue;
    $hit = dirDirujuk($root, $nama);
    if ($hit) { $ditahan[] = "$nama/ dirujuk kode: " . implode(', ', $hit); continue; }
    $fs = berkasDalam("$root/$nama"); $masalah = [];
    if ($nama === 'rab_kirim') foreach ($fs as $f) {
        $r = substr($f, strlen("$root/$nama/"));
        if (str_starts_with($r, 'routes/') || str_starts_with($r, 'docs/') || $r === 'composer.json') continue;   // wajar berbeda
        $live = "$root/$r";
        if (!is_file($live)) $masalah[] = "$r (TIDAK ADA di proyek)"; elseif (md5_file($live) !== md5_file($f)) $masalah[] = "$r (BEDA dengan proyek)";
    }
    if ($masalah && $nama === 'rab_kirim' && $paksaRab) { fwrite(STDERR, "Catatan: rab_kirim ikut dipindah walau " . count($masalah) . " berkas kode berbeda (--paksa-rab-kirim).\n"); $masalah = []; }
    if ($masalah) { $ditahan[] = "$nama/ DITAHAN: berkas kode berikut berbeda/tak ada di proyek, periksa manual:\n      - " . implode("\n      - ", array_slice($masalah, 0, 15)) . (count($masalah) > 15 ? "\n      ... dan " . (count($masalah)-15) . " lainnya" : '') . ($nama === 'rab_kirim' ? "\n      (bila Anda sudah memastikan rab_kirim lebih lama, tambahkan --paksa-rab-kirim)" : ''); continue; }
    foreach ($fs as $f) $tambah($f, "Folder $nama/", $nama === 'rab_kirim' ? 'salinan paket kiriman; kode identik dengan proyek' : 'sisa kiriman, tidak dirujuk kode');
}
// 4) opsi docs / fase
if ($optDocs) foreach (berkasDalam("$root/docs") as $f) {
    if (str_contains($f, '/docs/arsip/')) continue; $n = basename($f);
    if (fm('PASANG_*.md', $n) || fm('PROMPT_LANJUT_*.md', $n)) $tambah($f, 'Docs lama (--docs)', 'instruksi pasang / prompt sesi lama');
}
if ($optFase && is_file("$root/tools/fase3_extract.php")) $tambah("$root/tools/fase3_extract.php", 'Alat refactor (--fase)', 'alat Fase 3');

// ---- laporan
ksort($kand); $perKat = [];
foreach ($kand as $p => [$k, $a]) $perKat[$k][] = [$p, $a];
$total = 0;
foreach ($perKat as $k => $list) {
    $uk = array_sum(array_map(fn($x) => filesize($x[0]), $list)); $total += count($list);
    echo "\n== $k: " . count($list) . " berkas (" . ukuran($uk) . ")\n";
    $tampil = array_slice($list, 0, 12);
    foreach ($tampil as [$p, $a]) echo "   - " . substr($p, strlen($root)+1) . "   [$a]\n";
    if (count($list) > 12) echo "   ... dan " . (count($list)-12) . " berkas lain\n";
}
if ($ditahan) { echo "\n== SENGAJA DITAHAN (periksa manual)\n"; foreach ($ditahan as $d) echo "   * $d\n"; }
$cad = glob("$root/storage/app/cadangan-rute-*", GLOB_ONLYDIR) ?: [];
if ($cad) { echo "\n== Info: cadangan dari Bersihkan-Rute.php (boleh dihapus manual bila routing sudah yakin):\n"; foreach ($cad as $c) echo "   - " . substr($c, strlen($root)+1) . "\n"; }
echo "\nDiabaikan karena dilindungi/bukan kandidat: kode inti (app, config, database, resources, routes, tests, public, vendor, storage, node_modules), .env*, artisan, composer.*, package*.json, phpunit.xml*, README.md, Capture-Baseline.ps1" . ($optFase ? '' : ", Fase*.ps1 (pakai --fase untuk ikut)") . ".\n";
if (!$kand) { echo "\nTidak ada yang perlu dirapikan.\n"; exit(0); }
echo "\nTotal kandidat: $total berkas.\n";
if (!$arsip) { echo "Simulasi saja. Jalankan  php Bersihkan-Proyek.php --arsip  untuk memindahkan ke _arsip/.\n"; exit(0); }

// ---- pindahkan
$tujuan = "$root/_arsip/" . date('Ymd-His'); $gagal = 0;
foreach ($kand as $p => $_) {
    $t = $tujuan . '/' . substr($p, strlen($root)+1); @mkdir(dirname($t), 0777, true);
    if (!@rename($p, $t)) { if (@copy($p, $t)) unlink($p); else { $gagal++; fwrite(STDERR, "gagal memindahkan: " . substr($p, strlen($root)+1) . "\n"); } }
}
// hapus folder kosong di area aman (git tidak melacak folder kosong)
$aman = ['app','config','database','resources','routes','tests','deploy','docs','tools','rab_kirim','batch_1_2_data','patches'];
$kosong = 0;
foreach ($aman as $d) { if (!is_dir("$root/$d")) continue;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$d", FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) if ($f->isDir() && @rmdir($f->getPathname())) $kosong++;
    if (count(scandir("$root/$d")) === 2 && in_array($d, ['rab_kirim','batch_1_2_data','patches','tools'], true) && @rmdir("$root/$d")) $kosong++;
}
echo "\nSELESAI. Dipindah: " . ($total - $gagal) . " berkas -> " . substr($tujuan, strlen($root)+1) . "  (folder kosong dibersihkan: $kosong, gagal: $gagal)\n";
echo "Langkah berikut: php artisan test ; git add -A ; git commit ; lalu hapus _arsip/ bila sudah yakin (riwayatnya tetap ada di git).\n";
