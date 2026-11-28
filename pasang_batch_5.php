<?php
/**
 * Batch 5 (lupa dan reset kata sandi): pasang 2 patch kecil.
 *  1. routes/web/panel.php  -> require routes/web/batch24.php di dalam grup Route::prefix('panel')->name('web.')
 *  2. resources/views/pages/auth/login.blade.php -> tautan "Lupa kata sandi?"
 * Jalankan dari akar proyek, setelah zip diekstrak: php pasang_batch_5.php   (aman dijalankan berulang, cadangan *.bak-batch-5)
 */
$root = __DIR__;
$ok = true;

$patch = function (string $rel, callable $ubah) use ($root, &$ok) {
    $p = $root . '/' . $rel;
    if (! is_file($p)) { echo "GAGAL: berkas tidak ada: $rel\n"; $ok = false; return; }
    $isi = file_get_contents($p);
    $baru = $ubah($isi);
    if ($baru === null) { echo "GAGAL: anchor tidak cocok: $rel\n"; $ok = false; return; }
    if ($baru === $isi) { echo "SUDAH: $rel\n"; return; }
    copy($p, $p . '.bak-batch-5');
    file_put_contents($p, $baru);
    echo "OK: $rel\n";
};

foreach (['app/Http/Controllers/Web/Auth/PasswordResetController.php', 'routes/web/batch24.php',
          'resources/views/pages/auth/forgot-password.blade.php', 'resources/views/pages/auth/reset-password.blade.php'] as $f) {
    if (! is_file($root . '/' . $f)) { echo "GAGAL: berkas baru belum diekstrak: $f\n"; $ok = false; }
}

$patch('routes/web/panel.php', function ($s) {
    if (str_contains($s, 'batch24.php')) return $s;
    $pola = "~^([ \t]*)(Route::post\('masuk', \[LoginController::class, 'store'\]\)[^\r\n]*->name\('login\.store'\);)(\r?\n)~m";
    $n = preg_replace($pola, '$1$2$3$1// B24 (Batch 5): lupa dan reset kata sandi$3$1require __DIR__ . \'/batch24.php\';$3', $s, 1, $c);
    return $c ? $n : null;
});

$patch('resources/views/pages/auth/login.blade.php', function ($s) {
    if (str_contains($s, 'web.password.request')) return $s;
    $nl = str_contains($s, "\r\n") ? "\r\n" : "\n";
    $tautan = '<p class="hint" style="text-align:center;margin-top:.8rem"><a href="{{ route(\'web.password.request\') }}">Lupa kata sandi?</a></p>';
    $n = preg_replace('~</form>(\r?\n)~', '</form>' . $nl . $tautan . '$1', $s, 1, $c);
    return $c ? $n : null;
});

echo $ok ? "\nSelesai. Jalankan: php artisan view:clear; php artisan route:clear; php artisan test --filter=PasswordResetWebTest\n"
         : "\nAda yang GAGAL. Kirim baris GAGAL di atas.\n";
