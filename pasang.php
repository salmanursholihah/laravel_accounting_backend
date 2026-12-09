<?php
/**
 * Pasang otomatis 4 edit untuk landing dinamis + halaman Daftar.
 * Jalankan dari ROOT proyek, setelah semua file di zip disalin:   php pasang.php
 * Aman dijalankan berulang (idempoten). Setiap file yang diubah dicadangkan sebagai <nama>.bak-landing.
 */
$root = getcwd();
$ok = true;

function say(string $m): void { echo $m . PHP_EOL; }

function patch(string $rel, string $marker, callable $fn): bool
{
    global $root;
    $p = $root . '/' . $rel;
    if (! is_file($p)) { say("GAGAL  $rel tidak ditemukan (jalankan dari root proyek)"); return false; }
    $s = file_get_contents($p);
    if (str_contains($s, $marker)) { say("SKIP   $rel sudah terpasang"); return true; }
    $eol = str_contains($s, "\r\n") ? "\r\n" : "\n";
    $new = $fn($s, $eol);
    if ($new === null || $new === $s) { say("GAGAL  $rel: titik sisip tidak ditemukan, edit manual (lihat INSTALL.md)"); return false; }
    copy($p, $p . '.bak-landing');
    file_put_contents($p, $new);
    say("OK     $rel");
    return true;
}

// 1a. routes/web/superadmin.php
$ok &= patch('routes/web/superadmin.php', 'SuperAdmin\\LandingController', function ($s, $e) {
    $s = preg_replace('/^use Illuminate\\\\Support\\\\Facades\\\\Route;/m', 'use App\\Http\\Controllers\\SuperAdmin\\LandingController;' . $e . 'use Illuminate\\Support\\Facades\\Route;', $s, 1, $n1);
    $rutas = [
        "        // Halaman depan (landing) yang kontennya diatur Super Admin",
        "        Route::get('halaman-depan', [LandingController::class, 'index'])->name('landing.index');",
        "        Route::post('halaman-depan/urutan', [LandingController::class, 'order'])->name('landing.order');",
        "        Route::get('halaman-depan/{kunci}', [LandingController::class, 'edit'])->name('landing.edit');",
        "        Route::put('halaman-depan/{kunci}', [LandingController::class, 'update'])->name('landing.update');",
        "        Route::post('halaman-depan/{kunci}/status', [LandingController::class, 'toggle'])->name('landing.toggle');",
        "        Route::post('halaman-depan/{kunci}/kembalikan', [LandingController::class, 'reset'])->name('landing.reset');",
    ];
    $s = preg_replace('/^(\s*Route::post\(\'branding\/kembalikan\'.*)$/m', '$1' . $e . $e . implode($e, $rutas), $s, 1, $n2);
    return ($n1 && $n2) ? $s : null;
});

// 1b. routes/web/panel.php  (inilah yang membuat /panel/daftar ada)
$ok &= patch('routes/web/panel.php', "panel/daftar.php", function ($s, $e) {
    $s = preg_replace('/^(\s*require __DIR__ \. \'\/panel\/undangan-langganan\.php\';)\s*$/m', '$1' . $e . "    require __DIR__ . '/panel/daftar.php';", $s, 1, $n);
    return $n ? $s : null;
});

// 1c. menu Super Admin
$ok &= patch('resources/views/superadmin/layout.blade.php', 'sa.landing.index', function ($s, $e) {
    $s = str_replace("'Tampilan' => [['sa.branding.index', 'sa.branding.*', 'Tampilan & logo']]", "'Tampilan' => [['sa.branding.index', 'sa.branding.*', 'Tampilan & logo'], ['sa.landing.index', 'sa.landing.*', 'Halaman depan']]", $s, $n);
    return $n ? $s : null;
});

// 1d. tautan Daftar di halaman login
$ok &= patch('resources/views/pages/auth/login.blade.php', 'web.register', function ($s, $e) {
    $blok = "@if (\\App\\Services\\Platform\\Landing\\LandingContent::registrationOpen())" . $e
        . "<p class=\"hint\" style=\"text-align:center\">Belum punya akun? <a href=\"{{ route('web.register') }}\">Daftar</a></p>" . $e . "@endif";
    $s = preg_replace('/^(<p class="hint"[^\n]*web\.password\.request[^\n]*<\/p>)\s*$/m', '$1' . $e . $blok, $s, 1, $n);
    return $n ? $s : null;
});

// cek berkas patch sudah disalin
foreach (['app/Http/Controllers/Web/Auth/RegisterController.php', 'routes/web/panel/daftar.php', 'resources/views/pages/auth/register.blade.php', 'app/Services/Platform/Landing/LandingContent.php'] as $f) {
    if (! is_file("$root/$f")) { say("GAGAL  berkas belum disalin: $f"); $ok = false; }
}

say($ok ? PHP_EOL . 'Selesai. Lanjut: php artisan migrate && php artisan route:clear && php artisan view:clear' : PHP_EOL . 'Ada langkah gagal, perbaiki dulu lalu jalankan ulang.');
exit($ok ? 0 : 1);
