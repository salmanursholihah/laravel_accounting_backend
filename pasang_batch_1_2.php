<?php
/**
 * Pasang Batch 1-2: menu Log Aktivitas + label "Segera" + halaman show dokumen (banner, tab Jurnal/Terkait/Pembayaran/Riwayat, dialog Void).
 * Jalankan dari akar proyek Laravel:  php pasang_batch_1_2.php
 * Aman dijalankan ulang (idempotent). Setiap berkas yang diubah dicadangkan sekali sebagai <berkas>.bak-batch-1-2.
 */
$root = __DIR__;
$data = $root . '/batch_1_2_data';
$ok = true;

function baca(string $p): string { return str_replace("\r\n", "\n", file_get_contents($p)); }
function tulis(string $p, string $isi, bool $crlf): void { file_put_contents($p, $crlf ? str_replace("\n", "\r\n", $isi) : $isi); }
function cadang(string $p): void { if (! file_exists($p . '.bak-batch-1-2')) { copy($p, $p . '.bak-batch-1-2'); echo "  cadangan: {$p}.bak-batch-1-2\n"; } }
function adaCrlf(string $p): bool { return str_contains(file_get_contents($p), "\r\n"); }

/** Ganti tepat satu kemunculan; hentikan bila anchor tidak ditemukan agar tidak merusak berkas. */
function ganti(string $berkas, string $tanda, array $pasangan): bool
{
    if (! file_exists($berkas)) { echo "GAGAL: {$berkas} tidak ada\n"; return false; }
    $isi = baca($berkas);
    if (str_contains($isi, $tanda)) { echo "  lewati (sudah terpasang): {$berkas}\n"; return true; }
    foreach ($pasangan as [$lama, $baru]) {
        if (substr_count($isi, $lama) !== 1) { echo "GAGAL: anchor tidak unik/tidak ditemukan di {$berkas}:\n  " . strtok($lama, "\n") . "\n  (berkas tidak diubah)\n"; return false; }
        $isi = str_replace($lama, $baru, $isi);
    }
    cadang($berkas);
    tulis($berkas, $isi, adaCrlf($berkas));
    echo "  dipatch: {$berkas}\n";
    return true;
}

echo "1) Navigation.php\n";
$ok = ganti($root . '/app/Support/Web/Navigation.php', 'SEGERA = [', [
    ["    private const MODUL = [", <<<'PHP'
    /** Fitur integrasi yang diberi label "Segera" di panel fitur (prototipe). Yang sudah aktif didaftarkan di config/kasira.php 'segera_aktif'. */
    public const SEGERA = [
        'Toko Aplikasi', 'SmartLink e-Banking', 'SmartLink Virtual Account', 'SmartLink e-Payment',
        'SmartLink e-Commerce', 'Check In', 'e-Faktur Coretax', 'Analisa AI',
    ];

    private const MODUL = [
PHP],
    ["            ['label' => 'Beranda', 'route' => 'web.dashboard', 'match' => 'web.dashboard', 'fitur' => null],\n",
     "            ['label' => 'Beranda', 'route' => 'web.dashboard', 'match' => 'web.dashboard', 'fitur' => null],\n"
     . "            ['label' => 'Log Aktivitas', 'route' => 'web.reports.activity-log', 'match' => 'web.reports.activity-log', 'fitur' => 'khusus:lihat_log'],\n"],
    ["        return array_values(array_filter(\$all, fn (array \$i) => \$i['fitur'] === null\n            || (\$user !== null && \$this->checker->can(\$user, \$i['fitur'], 'view'))));",
     <<<'PHP'
        return array_values(array_filter($all, function (array $i) use ($user) {
            if ($i['fitur'] === null) {
                return true;
            }
            if ($user === null) {
                return false;
            }
            if (str_starts_with($i['fitur'], 'khusus:')) { // hak khusus, mis. 'khusus:lihat_log'
                return $this->checker->can($user, 'khusus', substr($i['fitur'], 7));
            }

            return $this->checker->can($user, $i['fitur'], 'view');
        }));
PHP],
    ["            \$kartu = ['label' => \$i['label'], 'route' => \$i['route'], 'match' => \$i['match']];",
     "            \$kartu = ['label' => \$i['label'], 'route' => \$i['route'], 'match' => \$i['match'],\n"
     . "                'segera' => in_array(\$i['label'], self::SEGERA, true) && ! in_array(\$i['label'], (array) config('kasira.segera_aktif', []), true)];"],
]) && $ok;

echo "2) sidebar.blade.php (label Segera)\n";
$ok = ganti($root . '/resources/views/layouts/partials/sidebar.blade.php', '<em>Segera</em>', [
    ['href="{{ route($it[\'route\']) }}">{{ $it[\'label\'] }}</a>',
     'href="{{ route($it[\'route\']) }}">{{ $it[\'label\'] }}@if (! empty($it[\'segera\'])) <em>Segera</em> @endif</a>'],
]) && $ok;

echo "3) styles.blade.php\n";
$styles = $root . '/resources/views/layouts/partials/styles.blade.php';
$css = rtrim(baca($data . '/css.txt')) . "\n";
$ok = ganti($styles, '/* Batch 1-2:', [["</style>", $css . "</style>"]]) && $ok;

echo "4) Berkas baru\n";
foreach (['app/Services/Accounting/DocumentLinks/DocumentDetailService.php', 'config/kasira.php',
    'resources/views/pages/partials/_doc_banner.blade.php', 'resources/views/pages/partials/_doc_tabs.blade.php',
    'resources/views/pages/partials/_doc_panes.blade.php', 'resources/views/pages/partials/_void_dialog.blade.php',
    'tests/Feature/Web/DocumentDetailWebTest.php'] as $f) {
    echo file_exists($root . '/' . $f) ? "  ada: {$f}\n" : "GAGAL: {$f} belum diekstrak ke tempatnya\n";
    $ok = file_exists($root . '/' . $f) && $ok;
}

echo "5) Halaman show dokumen (trade)\n";
$show = $root . '/resources/views/pages/trade/documents/show.blade.php';
if (! file_exists($show)) { echo "GAGAL: {$show} tidak ada\n"; $ok = false; }
else {
    $baru = baca($data . '/show.blade.php.baru');
    if (str_contains(baca($show), '_doc_tabs')) { echo "  lewati (sudah terpasang)\n"; }
    else { cadang($show); tulis($show, $baru, adaCrlf($show)); echo "  diganti: {$show}\n"; }
}

echo $ok ? "\nTerpasang.\nLangkah berikutnya: php artisan view:clear && php artisan config:clear\n"
         : "\nAda langkah gagal. Periksa pesan GAGAL di atas; berkas yang gagal tidak diubah.\n";
exit($ok ? 0 : 1);
