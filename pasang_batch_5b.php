<?php

/**
 * Batch 5b (2FA): pasang dua baris require di routes/web/panel.php dan satu tautan "Keamanan" di layout panel.
 * Jalankan dari akar proyek (satu folder dengan artisan), SETELAH zip batch_5b diekstrak ke akar proyek:
 *   php pasang_batch_5b.php
 * Aman dijalankan berulang. Membuat cadangan *.bak-batch-5b sebelum mengubah berkas.
 */

$root = __DIR__;
$gagal = false;

function lapor(string $status, string $pesan): void
{
    echo str_pad($status, 7) . $pesan . PHP_EOL;
}

// 1. Berkas baru dari zip harus sudah ada.
$wajib = [
    'database/migrations/2026_11_28_000001_add_two_factor_to_users_table.php',
    'app/Services/Platform/Auth/TotpService.php',
    'app/Http/Controllers/Web/Auth/TwoFactorChallengeController.php',
    'app/Http/Controllers/Web/Account/SecurityController.php',
    'routes/web/batch25.php',
    'routes/web/batch26.php',
    'resources/views/pages/auth/two-factor-challenge.blade.php',
    'resources/views/pages/account/security.blade.php',
];
foreach ($wajib as $f) {
    if (! is_file("$root/$f")) {
        lapor('GAGAL:', "berkas baru belum diekstrak: $f");
        $gagal = true;
    }
}
if ($gagal) {
    exit(1);
}

/** Sisipkan $baris setelah baris ke-$idx dengan indentasi yang sama. */
function sisipSetelah(array &$lines, int $idx, string $baris, string $eol): void
{
    preg_match('/^(\s*)/', $lines[$idx], $m);
    array_splice($lines, $idx + 1, 0, [$m[1] . $baris]);
}

function bacaBaris(string $path, ?string &$eol): array
{
    $isi = file_get_contents($path);
    $eol = str_contains($isi, "\r\n") ? "\r\n" : "\n";

    return explode($eol, $isi);
}

// 2. routes/web/panel.php
$panel = "$root/routes/web/panel.php";
if (! is_file($panel)) {
    lapor('GAGAL:', 'routes/web/panel.php tidak ada');
    exit(1);
}
$isiPanel = file_get_contents($panel);
$perluTulis = false;
$lines = bacaBaris($panel, $eol);

// 2a. batch25 (tamu): tepat di bawah require batch24 yang berada SEBELUM grup web.auth.
if (str_contains($isiPanel, 'batch25.php')) {
    lapor('SUDAH', 'panel.php: batch25 sudah ada');
} else {
    $idxAuth = null;
    foreach ($lines as $i => $l) {
        if (str_contains($l, "Route::middleware('web.auth')->group(")) {
            $idxAuth = $i;
            break;
        }
    }
    $idx24 = null;
    foreach ($lines as $i => $l) {
        if (preg_match("/require\s+__DIR__\s*\.\s*'\/batch24\.php'\s*;/", $l)) {
            $idx24 = $i;
            break;
        }
    }
    if ($idx24 === null || $idxAuth === null || $idx24 > $idxAuth) {
        lapor('GAGAL:', "anchor tidak cocok: panel.php. Cari baris require batch24.php di bawah Route::post('masuk', ...) (sebelum Route::middleware('web.auth')) dan tambahkan di bawahnya: require __DIR__ . '/batch25.php';");
        $gagal = true;
    } else {
        sisipSetelah($lines, $idx24, "require __DIR__ . '/batch25.php';", $eol);
        $perluTulis = true;
        lapor('OK', 'panel.php: batch25 dipasang di bagian tamu');
    }
}

// 2b. batch26 (login): di dalam grup company.web, di bawah require batch23.
if (str_contains($isiPanel, 'batch26.php')) {
    lapor('SUDAH', 'panel.php: batch26 sudah ada');
} else {
    $idxCompany = null;
    foreach ($lines as $i => $l) {
        if (str_contains($l, "Route::middleware('company.web')->group(")) {
            $idxCompany = $i;
            break;
        }
    }
    $idx23 = null;
    foreach ($lines as $i => $l) {
        if (preg_match("/require\s+__DIR__\s*\.\s*'\/batch23\.php'\s*;/", $l)) {
            $idx23 = $i;
        }
    }
    if ($idx23 === null || $idxCompany === null || $idx23 < $idxCompany) {
        lapor('GAGAL:', "anchor tidak cocok: panel.php. Di dalam grup Route::middleware('company.web'), di bawah require batch23.php, tambahkan: require __DIR__ . '/batch26.php';");
        $gagal = true;
    } else {
        sisipSetelah($lines, $idx23, "require __DIR__ . '/batch26.php';", $eol);
        $perluTulis = true;
        lapor('OK', 'panel.php: batch26 dipasang di grup company.web');
    }
}

if ($perluTulis) {
    copy($panel, $panel . '.bak-batch-5b');
    file_put_contents($panel, implode($eol, $lines));
}

// 3. layouts/app.blade.php: tautan "Keamanan" sebelum tombol Keluar.
$layout = "$root/resources/views/layouts/app.blade.php";
if (! is_file($layout)) {
    lapor('GAGAL:', 'resources/views/layouts/app.blade.php tidak ada');
    $gagal = true;
} elseif (str_contains(file_get_contents($layout), 'web.security.index')) {
    lapor('SUDAH', 'layout: tautan Keamanan sudah ada');
} else {
    $lines = bacaBaris($layout, $eol);
    $idx = null;
    foreach ($lines as $i => $l) {
        if (str_contains($l, "route('web.logout')") && str_contains($l, '<form')) {
            $idx = $i;
            break;
        }
    }
    if ($idx === null) {
        lapor('GAGAL:', "anchor tidak cocok: layouts/app.blade.php (baris <form ... route('web.logout') ...>). Tambahkan manual sebelum form itu: <a class=\"btn btn-sm\" href=\"{{ route('web.security.index') }}\">Keamanan</a>");
        $gagal = true;
    } else {
        preg_match('/^(\s*)/', $lines[$idx], $m);
        array_splice($lines, $idx, 0, [$m[1] . '<a class="btn btn-sm" href="{{ route(\'web.security.index\') }}">Keamanan</a>']);
        copy($layout, $layout . '.bak-batch-5b');
        file_put_contents($layout, implode($eol, $lines));
        lapor('OK', 'layout: tautan Keamanan dipasang');
    }
}

echo PHP_EOL;
if ($gagal) {
    echo 'Ada langkah GAGAL. Kirim baris GAGAL di atas.' . PHP_EOL;
    exit(1);
}
echo 'Selesai. Berikutnya: php artisan migrate && php artisan view:clear && php artisan route:clear' . PHP_EOL;
echo 'Lalu: php artisan route:list --path=keamanan ; php artisan route:list --path=masuk/verifikasi' . PHP_EOL;
echo 'Tes:  php artisan test --filter="TotpServiceTest|TwoFactorWebTest|PasswordResetWebTest"' . PHP_EOL;
