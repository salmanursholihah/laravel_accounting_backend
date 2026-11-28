<?php
/**
 * Pemasang Batch 3: Pratinjau Jurnal, info limit kredit/stok/HPP, label "Ajukan Persetujuan", peringatan periode terkunci.
 * Jalankan dari akar proyek (folder yang berisi artisan):  php pasang_batch_3.php
 * Aman dijalankan ulang. Berhenti TANPA mengubah apa pun bila ada anchor yang tidak cocok. Cadangan: *.bak-batch-3
 * Menangani akhir baris CRLF (Windows) maupun LF.
 */
$root = getcwd();
if (! is_file($root . '/artisan')) { fwrite(STDERR, "GAGAL: jalankan dari akar proyek (folder berisi artisan).\n"); exit(1); }
$here = __DIR__;

function rd(string $p): array { $raw = file_get_contents($p); $crlf = str_contains($raw, "\r\n"); return [str_replace("\r\n", "\n", $raw), $crlf]; }
function wr(string $p, string $lf, bool $crlf): void { copy($p, $p . '.bak-batch-3'); file_put_contents($p, $crlf ? str_replace("\n", "\r\n", $lf) : $lf); }

$plan = []; // [path, newContentLF, crlf, label]
$skips = [];

// 1) berkas baru (disalin apa adanya)
$new = [
    'app/Services/Accounting/Posting/PostingPreviewService.php',
    'app/Http/Controllers/Web/Trade/FormAssistController.php',
    'resources/views/pages/partials/_journal_preview.blade.php',
    'resources/views/pages/partials/_journal_preview_host.blade.php',
    'tests/Feature/Web/JournalPreviewWebTest.php',
];
foreach ($new as $f) { if (! is_file("$here/$f")) { fwrite(STDERR, "GAGAL: berkas paket hilang: $f\n"); exit(1); } }

// 2) patch berkas lama
$methodsTrade = file_get_contents("$here/patches/trade_methods.php.txt");
$methodsStock = file_get_contents("$here/patches/stock_methods.php.txt");
$routesBlock = file_get_contents("$here/patches/routes.php.txt");

function patchInsertBefore(string $label, string $path, string $marker, callable $anchorFinder, string $insert, array &$plan): void {
    global $root;
    $full = "$root/$path";
    if (! is_file($full)) { fwrite(STDERR, "GAGAL: anchor $label: berkas tidak ada ($path)\n"); exit(1); }
    [$c, $crlf] = rd($full);
    if (str_contains($c, $marker)) { echo "lewati (sudah terpasang): $label\n"; return; }
    $pos = $anchorFinder($c);
    if ($pos === null) { fwrite(STDERR, "GAGAL: anchor $label tidak ditemukan di $path. Tempelkan pesan ini ke Claude.\n"); exit(1); }
    $plan[] = [$full, substr($c, 0, $pos) . $insert . substr($c, $pos), $crlf, $label];
}

patchInsertBefore('TradeDocumentController', 'app/Http/Controllers/Web/Trade/TradeDocumentController.php', 'function previewJournal(',
    fn ($c) => preg_match('~^    // -{20,} pembantu~m', $c, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : null, $methodsTrade, $plan);
patchInsertBefore('StockDocumentController', 'app/Http/Controllers/Web/Stock/StockDocumentController.php', 'function previewJournal(',
    fn ($c) => preg_match('~^    // -{20,} pembantu~m', $c, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] : null, $methodsStock, $plan);
patchInsertBefore('routes/web/panel.php', 'routes/web/panel.php', 'batch3-preview',
    function ($c) { $p = strpos($c, '// Batch dokumen 3 (Persediaan + Perintah Pembayaran)'); if ($p === false) { return null; } return strrpos(substr($c, 0, $p), "\n") + 1; }, $routesBlock, $plan);

// 3) form dan show: ganti teks tombol + sisipkan host sebelum @endsection terakhir
function patchView(string $label, string $path, string $marker, array $replacements, string $hostInclude, array &$plan, bool $optional = false): void {
    global $root;
    $full = "$root/$path";
    if (! is_file($full)) { fwrite(STDERR, "GAGAL: anchor $label: berkas tidak ada ($path)\n"); exit(1); }
    [$c, $crlf] = rd($full);
    if (str_contains($c, $marker)) { echo "lewati (sudah terpasang): $label\n"; return; }
    foreach ($replacements as [$old, $newText]) {
        if (substr_count($c, $old) !== 1 && $optional) { echo "LEWATI (opsional): $label: tombol Posting tidak ditemukan tepat sekali; pratinjau di halaman show tidak dipasang. Form tetap dipasang.\n"; return; }
        if (substr_count($c, $old) !== 1) { fwrite(STDERR, "GAGAL: anchor $label: teks tidak ditemukan tepat sekali di $path:\n  $old\nTempelkan pesan ini ke Claude.\n"); exit(1); }
        $c = str_replace($old, $newText, $c);
    }
    $pos = strrpos($c, '@endsection');
    if ($pos === false) { fwrite(STDERR, "GAGAL: anchor $label: @endsection tidak ada di $path\n"); exit(1); }
    $c = substr($c, 0, $pos) . $hostInclude . "\n" . substr($c, $pos);
    $plan[] = [$full, $c, $crlf, $label];
}

$tradeBtn = <<<'BLADE'
<button type="submit" class="btn btn-brand">Simpan Draft</button>
        @if ($s['flow'] === 'post')
            <button type="button" class="btn" data-preview-url="{{ route("web.trade.{$doc}.preview-journal") }}" data-preview-mode="form" @if ($isEdit) data-draft-id="{{ $d->id }}" @endif>Pratinjau Jurnal</button>
        @else
            <span class="hint">Dokumen ini tidak menghasilkan jurnal.</span>
        @endif
BLADE;
$tradeHost = <<<'BLADE'
{{-- batch3-preview --}}
@include('pages.partials._journal_preview_host', [
    'assistUrl' => route("web.trade.{$doc}.form-info"),
    'side' => $s['side'],
    'checkStock' => in_array($doc, ['sales_invoice', 'sales_delivery', 'purchase_return'], true),
])
BLADE;
patchView('trade form', 'resources/views/pages/trade/documents/form.blade.php', 'batch3-preview',
    [['<button type="submit" class="btn btn-brand">Simpan Draft</button>', $tradeBtn]], $tradeHost, $plan);

$stockBtn = <<<'BLADE'
<button type="submit" class="btn btn-brand">Simpan Draft</button>
        @if (($s['flow'] ?? '') === 'post')
            <button type="button" class="btn" data-preview-url="{{ route("web.stockdoc.{$doc}.preview-journal") }}" data-preview-mode="form" @if ($isEdit) data-draft-id="{{ $d->id }}" @endif>Pratinjau Jurnal</button>
        @endif
BLADE;
$stockHost = <<<'BLADE'
{{-- batch3-preview --}}
@if (($s['flow'] ?? '') === 'post')
    @include('pages.partials._journal_preview_host', ['assistUrl' => null, 'side' => null, 'checkStock' => false])
@endif
BLADE;
patchView('stock form', 'resources/views/pages/stock/documents/form.blade.php', 'batch3-preview',
    [['<button type="submit" class="btn btn-brand">Simpan Draft</button>', $stockBtn]], $stockHost, $plan);

// show: tombol Posting -> label dinamis + tombol Pratinjau Jurnal. Anchor sama persis di trade dan stock.
foreach ([['trade show', 'trade', 'trade'], ['stock show', 'stock', 'stockdoc']] as [$label, $dir, $routeKind]) {
    $btn = <<<BLADE
<button type="button" class="btn" data-preview-url="{{ route("web.{$routeKind}.{\$doc}.preview-saved", \$d->id) }}" data-preview-mode="get">Pratinjau Jurnal</button>
            <button type="submit" class="btn btn-brand">{{ app(\App\Services\Accounting\Approval\ApprovalService::class)->requirementFor(\$doc, \$d, request()->user(), \App\Models\ApprovalRule::AKSI_POST) ? 'Ajukan Persetujuan' : 'Posting' }}</button>
BLADE;
    patchView($label, "resources/views/pages/$dir/documents/show.blade.php", 'batch3-preview',
        [['<button type="submit" class="btn btn-brand">Posting</button>', $btn]], "{{-- batch3-preview --}}\n@include('pages.partials._journal_preview_host')", $plan, true);
}

// terapkan: semua anchor sudah cocok, baru tulis
foreach ($new as $f) { @mkdir(dirname("$root/$f"), 0777, true); if (is_file("$root/$f")) { copy("$root/$f", "$root/$f.bak-batch-3"); } copy("$here/$f", "$root/$f"); echo "baru: $f\n"; }
foreach ($plan as [$full, $content, $crlf, $label]) { wr($full, $content, $crlf); echo "patch: $label\n"; }
echo "\nSelesai. Jalankan: php artisan view:clear && php artisan route:clear\n";
