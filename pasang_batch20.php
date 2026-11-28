<?php

/**
 * Pemasang Batch 20: Toko Aplikasi, e-Faktur Coretax, Analisa AI, dan penghapusan SPA /app.
 * Jalankan dari root proyek SETELAH ekstrak zip (pilih Replace):  php pasang_batch20.php
 * Aman dijalankan berulang kali: [OK] = diubah, [SUDAH] = sebelumnya sudah beres, [PERHATIAN] = perlu dicek manual.
 */

$root = __DIR__;
$ok = fn (string $m) => print("[OK] {$m}\n");
$sudah = fn (string $m) => print("[SUDAH] {$m}\n");
$warn = fn (string $m) => print("[PERHATIAN] {$m}\n");

/** Baca/tulis dengan mempertahankan akhir baris (CRLF/LF) berkas asli. */
function baca(string $path): ?string
{
    return is_file($path) ? file_get_contents($path) : null;
}

function eol(string $s): string
{
    return str_contains($s, "\r\n") ? "\r\n" : "\n";
}

// 1. routes/web/panel.php: require batch20 sesudah batch18
$f = "{$root}/routes/web/panel.php";
$s = baca($f);
if ($s === null) {
    $warn('routes/web/panel.php tidak ditemukan.');
} elseif (str_contains($s, "batch20.php")) {
    $sudah('panel.php: require batch20.php sudah ada');
} else {
    $nl = eol($s);
    $pola = "/^([ \t]*)require __DIR__ \. '\/batch18\.php';[^\r\n]*\r?\n/m";
    if (preg_match($pola, $s, $m, PREG_OFFSET_CAPTURE)) {
        $ind = $m[1][0];
        $pos = $m[0][1] + strlen($m[0][0]);
        $tambah = $nl . $ind . "// B20: Toko Aplikasi, e-Faktur Coretax, Analisa AI" . $nl . $ind . "require __DIR__ . '/batch20.php';" . $nl;
        file_put_contents($f, substr($s, 0, $pos) . $tambah . substr($s, $pos));
        $ok('panel.php: require batch20.php ditambahkan sesudah batch18.php');
    } else {
        $warn("panel.php: baris require batch18.php tidak ditemukan. Tambahkan manual di dalam grup company.web: require __DIR__ . '/batch20.php';");
    }
}

// 2. Navigation.php: tiga menu baru sesudah SmartLink e-Commerce
$f = "{$root}/app/Support/Web/Navigation.php";
$s = baca($f);
if ($s === null) {
    $warn('Navigation.php tidak ditemukan.');
} elseif (str_contains($s, 'web.tax.ctas.index')) {
    $sudah('Navigation.php: menu B20 sudah ada');
} else {
    $nl = eol($s);
    $pola = "/^([ \t]*)\['label' => 'SmartLink e-Commerce'[^\r\n]*\r?\n/m";
    if (preg_match($pola, $s, $m, PREG_OFFSET_CAPTURE)) {
        $ind = $m[1][0];
        $pos = $m[0][1] + strlen($m[0][0]);
        $baru = [
            "['label' => 'e-Faktur Coretax', 'route' => 'web.tax.ctas.index', 'match' => 'web.tax.ctas.*', 'fitur' => 'e_faktur_ctas'],",
            "['label' => 'Analisa AI', 'route' => 'web.reports.ai.index', 'match' => 'web.reports.ai.*', 'fitur' => 'analisa_ai'],",
            "['label' => 'Toko Aplikasi', 'route' => 'web.settings.app-store', 'match' => 'web.settings.app-store', 'fitur' => 'accurate_store'],",
        ];
        $tambah = implode('', array_map(fn ($b) => $ind . $b . $nl, $baru));
        file_put_contents($f, substr($s, 0, $pos) . $tambah . substr($s, $pos));
        $ok('Navigation.php: 3 menu ditambahkan (e-Faktur Coretax, Analisa AI, Toko Aplikasi)');
    } else {
        $warn("Navigation.php: baris 'SmartLink e-Commerce' tidak ditemukan. Tambahkan tiga menu manual (lihat docs/PROMPT_LANJUT_BATCH20.md).");
    }
}

// 3. Tes lama yang mengandaikan / -> /app
$f = "{$root}/tests/Feature/Web/PaymentTermWebTest.php";
$s = baca($f);
if ($s !== null) {
    if (str_contains($s, "assertRedirect('/app')")) {
        $baru = str_replace(["->assertRedirect('/app');", "\$this->get('/app')->assertOk();"], ["->assertRedirect('/panel');", "\$this->get('/app')->assertRedirect('/panel');"], $s);
        file_put_contents($f, $baru);
        $ok('PaymentTermWebTest: / dan /app kini diharapkan mengalihkan ke /panel');
    } else {
        $sudah('PaymentTermWebTest: sudah disesuaikan');
    }
}
$f = "{$root}/tests/Feature/ExampleTest.php";
$s = baca($f);
if ($s !== null && str_contains($s, '$response->assertStatus(200);')) {
    file_put_contents($f, str_replace('$response->assertStatus(200);', "\$response->assertRedirect('/panel');", $s));
    $ok('ExampleTest: / diharapkan mengalihkan ke /panel');
}

// 4. SPA lama: dipindah ke storage/arsip_spa (bukan dihapus), supaya bisa dipulihkan
$arsip = "{$root}/storage/arsip_spa";
foreach (['public/kasira' => 'public-kasira', 'resources/views/kasira' => 'views-kasira', 'resources/views/_legacy' => 'views-legacy'] as $asal => $tujuan) {
    $dari = "{$root}/{$asal}";
    if (! is_dir($dari)) {
        $sudah("{$asal} sudah tidak ada");
        continue;
    }
    if (! is_dir($arsip) && ! mkdir($arsip, 0775, true)) {
        $warn("Tidak bisa membuat {$arsip}");
        continue;
    }
    $ke = "{$arsip}/{$tujuan}";
    if (is_dir($ke)) {
        $ke .= '-' . date('His');
    }
    if (@rename($dari, $ke)) {
        $ok("{$asal} dipindah ke storage/arsip_spa/" . basename($ke));
    } else {
        $warn("Gagal memindahkan {$asal}. Pindahkan/hapus manual.");
    }
}

// 5. Sisa rujukan ke SPA yang masih ada di kode
$sisa = [];
foreach (['app', 'routes', 'resources/views', 'config'] as $dir) {
    if (! is_dir("{$root}/{$dir}")) {
        continue;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$dir}", FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }
        $isi = file_get_contents($file->getPathname());
        if (preg_match("/kasira\.app|asset\('kasira\//", $isi)) {
            $sisa[] = str_replace($root . DIRECTORY_SEPARATOR, '', $file->getPathname());
        }
    }
}
if ($sisa) {
    $warn("Masih ada rujukan ke SPA lama di: " . implode(', ', $sisa));
} else {
    $ok('Tidak ada rujukan ke SPA lama yang tersisa di kode');
}

echo "Selesai. Berikutnya: php artisan migrate && php artisan route:clear && php artisan optimize:clear\n";
