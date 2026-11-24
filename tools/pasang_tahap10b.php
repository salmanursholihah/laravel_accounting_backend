<?php
/*
 * Pemasang Tahap 10b (rute + provider). Jalankan dari FOLDER PROYEK Laravel:
 *
 *   php tools/pasang_tahap10b.php            -> simulasi (tidak mengubah apa pun)
 *   php tools/pasang_tahap10b.php --apply    -> terapkan (membuat cadangan *.bak.tahap10b)
 *   php tools/pasang_tahap10b.php --check    -> cek rute lewat `php artisan route:list` (setelah diterapkan)
 *
 * Aman dijalankan berulang: bagian yang sudah ada dilewati. Yang tidak yakin dikerjakan, hanya dilaporkan.
 */

$root = getcwd();
$apply = in_array('--apply', $argv, true);
$check = in_array('--check', $argv, true);
$out = [];
$say = function (string $tag, string $msg) use (&$out) { echo str_pad("[$tag]", 9) . $msg . PHP_EOL; $out[$tag] = ($out[$tag] ?? 0) + 1; };

if (!is_file("$root/artisan") || !is_dir("$root/app")) {
    fwrite(STDERR, "Jalankan dari folder proyek Laravel (artisan dan app/ tidak ditemukan di $root).\n");
    exit(2);
}

function write_file(string $path, string $new, bool $apply): void
{
    if (!$apply) return;
    if (!file_exists($path . '.bak.tahap10b')) copy($path, $path . '.bak.tahap10b');
    file_put_contents($path, $new);
}

function find_files(string $dir, string $name): array
{
    $r = [];
    if (!is_dir($dir)) return $r;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) if ($f->isFile() && $f->getFilename() === $name) $r[] = $f->getPathname();
    return $r;
}

/* ---------------------------------------------------------------- CEK RUTE */
if ($check) {
    $need = [
        // 3 laporan
        ['GET', 'reports/cash-flow'], ['GET', 'reports/sales'], ['GET', 'reports/purchases'],
        // Akses (akses.js)
        ['GET', 'access-groups'], ['POST', 'access-groups'], ['GET', 'access-groups/{}'], ['PUT', 'access-groups/{}'], ['DELETE', 'access-groups/{}'],
        ['GET', 'users'], ['POST', 'users/invitations'], ['DELETE', 'users/invitations/{}'], ['PUT', 'users/{}/role'], ['PUT', 'users/{}/status'],
        ['GET', 'activity-logs'],
        // Desain Cetakan (cetak.js)
        ['GET', 'print-templates'], ['POST', 'print-templates'], ['GET', 'print-templates/{}'], ['PUT', 'print-templates/{}'], ['DELETE', 'print-templates/{}'], ['GET', 'print-templates/default/{}'],
        // Pembelian lanjutan (pembelian.js)
        ['GET', 'purchase-orders'], ['GET', 'goods-receipts'], ['GET', 'purchase-down-payments'], ['GET', 'payment-orders'],
        // Retur (retur.js)
        ['GET', 'sales-returns'], ['POST', 'sales-returns'], ['GET', 'sales-invoices/{}/returnable-lines'],
        ['GET', 'purchase-returns'], ['POST', 'purchase-returns'], ['GET', 'purchase-invoices/{}/returnable-lines'],
        // HR (hr.js, payroll.js, recurring.js)
        ['GET', 'contacts'], ['GET', 'employees'], ['GET', 'salary-components'],
        ['GET', 'payroll-runs'], ['POST', 'payroll-runs'],
        ['GET', 'recurring-templates'], ['POST', 'recurring-templates'], ['POST', 'recurring-templates/{}/run'],
        // Batch A: Histori Bank (histbank.js)
        ['GET', 'bank-accounts'], ['GET', 'reports/bank-history/{}'],
    ];
    $json = shell_exec('php artisan route:list --json 2>&1');
    $rows = json_decode((string) $json, true);
    if (!is_array($rows)) {
        fwrite(STDERR, "route:list gagal (ada galat di provider/route?). Keluaran:\n" . substr((string) $json, 0, 1500) . "\n");
        exit(3);
    }
    $have = [];
    foreach ($rows as $r) {
        $uri = preg_replace('#^api/v1/#', '', $r['uri']);
        $uri = preg_replace('/\{[^}]+\}/', '{}', $uri);
        foreach (explode('|', $r['method']) as $m) $have[$m . ' ' . $uri] = true;
    }
    $miss = 0;
    foreach ($need as [$m, $u]) {
        if (isset($have["$m $u"])) { echo "  ok       $m $u\n"; } else { echo "  HILANG   $m $u\n"; $miss++; }
    }
    echo $miss ? "\n$miss rute belum ada.\n" : "\nSemua rute yang dipakai layar sudah terdaftar.\n";
    exit($miss ? 1 : 0);
}

echo $apply ? "MODE: TERAPKAN\n\n" : "MODE: SIMULASI (tambahkan --apply untuk menulis)\n\n";

/* ----------------------------------------- 1. Rute Arus Kas / Penjualan / Pembelian */
$rf = "$root/app/Modules/Accounting/routes.php";
if (!is_file($rf)) {
    $say('LEWAT', 'app/Modules/Accounting/routes.php tidak ditemukan; tambahkan rute laporan secara manual (lihat CATATAN-PASANG.txt).');
} else {
    $src = file_get_contents($rf);
    $nl = str_contains($src, "\r\n") ? "\r\n" : "\n";
    $lines = preg_split('/\R/', $src);
    $changed = false;

    // use (urutan abjad di antara use Controllers yang ada)
    foreach (['CashFlowController', 'SalesPurchaseReportController'] as $c) {
        $use = "use App\\Modules\\Accounting\\Http\\Controllers\\$c;";
        if (in_array($use, array_map('trim', $lines), true)) { $say('SUDAH', "use $c"); continue; }
        $pos = null; $last = null;
        foreach ($lines as $i => $l) {
            if (preg_match('/^use\s+App\\\\Modules\\\\Accounting\\\\Http\\\\Controllers\\\\(\w+);/', trim($l), $m)) {
                $last = $i;
                if ($pos === null && strcmp($m[1], $c) > 0) $pos = $i;
            }
        }
        if ($pos === null) $pos = $last !== null ? $last + 1 : null;
        if ($pos === null) { $say('LEWAT', "tidak menemukan blok use Controllers; tambahkan manual: $use"); continue; }
        array_splice($lines, $pos, 0, [$use]);
        $changed = true; $say('TAMBAH', "use $c");
    }

    // rute: disisipkan setelah pernyataan yang memuat reports/ar-aging
    $routes = [
        'reports/cash-flow' => "Route::get('reports/cash-flow', CashFlowController::class)->middleware('feature:laporan_keuangan,view');",
        'reports/sales' => "Route::get('reports/sales', [SalesPurchaseReportController::class, 'sales'])->middleware('feature:umur_piutang,view');",
        'reports/purchases' => "Route::get('reports/purchases', [SalesPurchaseReportController::class, 'purchases'])->middleware('feature:umur_utang,view');",
    ];
    $todo = [];
    foreach ($routes as $key => $stmt) {
        if (preg_match("#Route::get\(\s*['\"]" . preg_quote($key, '#') . "['\"]#", implode("\n", $lines))) { $say('SUDAH', "rute $key"); } else { $todo[] = $stmt; }
    }
    if ($todo) {
        $anchor = null; $first = null;
        foreach ($lines as $i => $l) if (str_contains($l, 'reports/ar-aging')) { $anchor = $first = $i; break; }
        if ($anchor === null) {
            $say('LEWAT', 'jangkar reports/ar-aging tidak ketemu; tempel manual di grup api/v1:' . PHP_EOL . '           ' . implode(PHP_EOL . '           ', $todo));
        } else {
            while ($anchor < count($lines) - 1 && !preg_match('/;\s*$/', $lines[$anchor])) $anchor++; // statement multibaris
            preg_match('/^(\s*)/', $lines[$first], $ind);
            $ins = array_map(fn($s) => $ind[1] . $s, $todo);
            array_splice($lines, $anchor + 1, 0, $ins);
            $changed = true; $say('TAMBAH', count($todo) . ' rute laporan (setelah reports/ar-aging)');
        }
    }
    if ($changed) write_file($rf, implode($nl, $lines), $apply);
}

/* ----------------------------------------------------------- 2. Provider di config/app.php */
$cfg = "$root/config/app.php";
$want = ['SalesB9ServiceProvider', 'PurchasingB5ServiceProvider', 'StockB8ServiceProvider'];
if (!is_file($cfg)) {
    $say('LEWAT', 'config/app.php tidak ditemukan.');
} else {
    $src = file_get_contents($cfg);
    $nl = str_contains($src, "\r\n") ? "\r\n" : "\n";
    $add = [];
    foreach ($want as $cls) {
        $files = find_files("$root/app", "$cls.php");
        if (count($files) !== 1) { $say('LEWAT', "$cls: ditemukan " . count($files) . ' berkas (perlu tepat 1). Daftarkan manual.'); continue; }
        $code = file_get_contents($files[0]);
        if (!preg_match('/^namespace\s+([^;]+);/m', $code, $ns)) { $say('LEWAT', "$cls: namespace tidak terbaca."); continue; }
        $fqcn = trim($ns[1]) . '\\' . $cls;
        if (str_contains($src, $fqcn . '::class') || str_contains($src, '\\' . $cls . '::class')) { $say('SUDAH', "provider $cls"); continue; }
        $add[] = $fqcn;
    }
    $changed = false;
    if ($add) {
        if (!preg_match('/^(\s*)App\\\\Providers\\\\RouteServiceProvider::class,\s*$/m', $src, $m, PREG_OFFSET_CAPTURE)) {
            $say('LEWAT', 'jangkar RouteServiceProvider tidak ketemu; tambahkan manual di providers: ' . implode(', ', array_map(fn($c) => "$c::class", $add)));
        } else {
            $end = $m[0][1] + strlen($m[0][0]);
            $ins = '';
            foreach ($add as $fqcn) { $ins .= $nl . $m[1][0] . $fqcn . '::class,'; $say('TAMBAH', "provider $fqcn"); }
            $src = substr($src, 0, $end) . $ins . substr($src, $end);
            $changed = true;
        }
    }
    if ($changed) write_file($cfg, $src, $apply);
}

/* ------------------------------------------------------- 3. routes_access.php (Platform) */
$ra = find_files("$root/app", 'routes_access.php');
if (count($ra) !== 1) {
    $say('LEWAT', 'routes_access.php: ditemukan ' . count($ra) . ' berkas (perlu tepat 1).');
} else {
    $dir = dirname($ra[0]);
    $pp = find_files($dir, 'PlatformServiceProvider.php') ?: find_files("$root/app", 'PlatformServiceProvider.php');
    if (count($pp) !== 1) {
        $say('LEWAT', 'PlatformServiceProvider.php: ditemukan ' . count($pp) . ' berkas. Muat manual: $this->loadRoutesFrom(__DIR__ . \'/routes_access.php\');');
    } else {
        $code = file_get_contents($pp[0]);
        if (str_contains($code, 'routes_access')) {
            $say('SUDAH', 'routes_access.php sudah dimuat PlatformServiceProvider');
        } else {
            $accessSrc = file_get_contents($ra[0]);
            $hasGroup = (bool) preg_match('/prefix\(|api\/v1|middleware\(/', $accessSrc);
            // Cari cara provider memuat routes.php; tiru barisnya.
            $nl = str_contains($code, "\r\n") ? "\r\n" : "\n";
            $manual = "muat manual dengan pembungkus yang sama seperti routes.php (prefix api/v1, middleware api + auth:sanctum + company).";
            if (!preg_match('/^([ \t]*)\$this->loadRoutesFrom\([^;]*[\'"]\/?routes\.php[\'"][^;]*\);[ \t]*$/m', $code, $m, PREG_OFFSET_CAPTURE)) {
                $say('LEWAT', 'tidak menemukan baris $this->loadRoutesFrom(.../routes.php); di ' . basename($pp[0]) . "; $manual");
            } elseif (!$hasGroup) {
                $say('LEWAT', 'routes_access.php tidak punya grup/prefix/middleware sendiri, jadi kemungkinan perlu pembungkus dari provider; ' . $manual);
            } elseif (str_contains($code, 'Route::')) {
                $say('LEWAT', basename($pp[0]) . ' membungkus rute dengan Route::..., risiko prefix ganda; ' . $manual);
            } else {
                $line = $m[0][0];
                $dup = str_replace('routes.php', 'routes_access.php', $line);
                $end = $m[0][1] + strlen($line);
                $code = substr($code, 0, $end) . $nl . $dup . substr($code, $end);
                write_file($pp[0], $code, $apply);
                $say('TAMBAH', 'muat routes_access.php di ' . basename($pp[0]));
            }
        }
    }
}

echo PHP_EOL . 'Ringkasan: ' . implode(', ', array_map(fn($k, $v) => "$k=$v", array_keys($out), $out)) . PHP_EOL;
if (!$apply) echo "Belum ada berkas yang diubah. Jalankan ulang dengan --apply.\n";
else echo "Selanjutnya: php artisan config:clear && php artisan route:clear && php tools/pasang_tahap10b.php --check\n";
