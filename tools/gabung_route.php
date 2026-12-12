<?php
/**
 * Gabungkan routes modular (routes/api/*, routes/web/*) menjadi routes/api.php dan routes/web.php.
 *
 * Pemakaian (dari root proyek Laravel, aman dijalankan berulang):
 *   php tools/gabung_route.php routes storage/route-gabungan
 *
 * Hasil: <folder-keluaran>/web.php dan <folder-keluaran>/api.php. File lama TIDAK diubah.
 *
 * Aturan penggabungan:
 *  - require __DIR__.'/x.php' diganti isi x.php di tempat yang sama (jadi grup middleware, awalan nama,
 *    dan urutan rute persis seperti sebelumnya).
 *  - BOM dibuang, semua "use" naik ke atas file dan dideduplikasi.
 *  - Nama kelas yang sama dari namespace berbeda (mis. dua AuthController) diberi alias otomatis.
 *  - web.php = web/index.php lalu web/superadmin.php. api.php = api/index.php.
 */

if ($argc < 3) {
    fwrite(STDERR, "Pemakaian: php gabung_route.php <folder routes> <folder keluaran>\n");
    exit(1);
}
$routes = rtrim(str_replace('\\', '/', $argv[1]), '/');
$out = rtrim(str_replace('\\', '/', $argv[2]), '/');
if (!is_dir($out) && !mkdir($out, 0777, true)) {
    fwrite(STDERR, "Gagal membuat folder keluaran $out\n");
    exit(1);
}

const REQUIRE_RE = '/^([ \t]*)require(?:_once)?\s+__DIR__\s*\.\s*([\'"])\/([^\'"]+)\2\s*;[ \t]*(\/\/[^\n]*)?$/m';
const USE_RE = '/^use\s+([A-Za-z0-9_\\\\]+)(?:\s+as\s+([A-Za-z0-9_]+))?\s*;[ \t]*\R?/m';

function bacaBersih(string $path): string
{
    $c = file_get_contents($path);
    if ($c === false) {
        fwrite(STDERR, "Tidak bisa membaca $path\n");
        exit(1);
    }
    $c = preg_replace('/^\xEF\xBB\xBF/', '', $c);       // BOM
    $c = str_replace("\r\n", "\n", $c);
    $c = preg_replace('/^\s*<\?php[ \t]*\n?/', '', $c, 1); // tag pembuka
    $c = preg_replace('/\?>\s*$/', '', $c);
    return $c;
}

/** @return array<string,string> alias => FQCN, dibaca dari "use" level atas (kolom 0) */
function bacaUse(string $kode): array
{
    $map = [];
    if (preg_match_all(USE_RE, $kode, $m, PREG_SET_ORDER)) {
        foreach ($m as $x) {
            $fq = ltrim($x[1], '\\');
            $alias = $x[2] ?? '' ?: basename(str_replace('\\', '/', $fq));
            $map[$alias] = $fq;
        }
    }
    return $map;
}

function periksaSisaUse(string $kode, string $file): void
{
    if (preg_match('/^[ \t]+use\s+[A-Za-z\\\\]/m', $kode) || preg_match('/^use\s+(function|const)\b/m', $kode)
        || preg_match('/^use\s+[A-Za-z0-9_\\\\]+\\\\\{/m', $kode)) {
        fwrite(STDERR, "PERINGATAN: $file memakai bentuk 'use' yang tidak didukung (grup/function/const/menjorok). Periksa manual.\n");
        exit(2);
    }
}

/** Kumpulkan semua file yang terlibat (rekursif lewat require) beserta use-nya. */
function kumpulkan(string $file, array &$semua): void
{
    $kode = bacaBersih($file);
    periksaSisaUse($kode, $file);
    $semua[$file] = bacaUse($kode);
    if (preg_match_all(REQUIRE_RE, $kode, $m, PREG_SET_ORDER)) {
        foreach ($m as $x) {
            $anak = dirname($file) . '/' . $x[3];
            if (!is_file($anak)) {
                fwrite(STDERR, "File dirujuk tidak ada: $anak (dari $file)\n");
                exit(1);
            }
            kumpulkan($anak, $semua);
        }
    }
}

function namaAlias(string $short, string $fq, array $grup, array $dipakai): string
{
    $segs = explode('\\', $fq);
    array_pop($segs);
    $segs = array_values(array_filter($segs, fn ($s) => !in_array($s, ['App', 'Http', 'Controllers'], true)));
    $pakai = [];
    for ($i = count($segs) - 1; $i >= 0; $i--) {
        if (stripos($short, $segs[$i]) === false) {
            array_unshift($pakai, $segs[$i]);
        }
        $cand = implode('', $pakai) . $short;
        if ($pakai && !isset($dipakai[$cand])) {
            return $cand;
        }
    }
    $n = 2;
    while (isset($dipakai[$short . $n])) {
        $n++;
    }
    return $short . $n;
}

/** Ganti rujukan kelas (Nama::class, new Nama, instanceof Nama) sesuai peta ganti-nama. */
function gantiRujukan(string $kode, array $peta): string
{
    if (!$peta) {
        return $kode;
    }
    $t = token_get_all("<?php\n" . $kode);
    $sig = [];
    foreach ($t as $i => $tok) {
        if (!(is_array($tok) && in_array($tok[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true))) {
            $sig[] = $i;
        }
    }
    $pos = array_flip($sig);
    $hasil = '';
    foreach ($t as $i => $tok) {
        if ($i === 0) {
            continue; // "<?php\n"
        }
        if (is_array($tok) && $tok[0] === T_STRING && isset($peta[$tok[1]])) {
            $p = $pos[$i];
            $prev = $p > 0 ? $t[$sig[$p - 1]] : null;
            $next = isset($sig[$p + 1]) ? $t[$sig[$p + 1]] : null;
            $prevT = is_array($prev) ? $prev[0] : $prev;
            $nextT = is_array($next) ? $next[0] : $next;
            $blokir = in_array($prevT, [T_NS_SEPARATOR, T_DOUBLE_COLON, T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_FUNCTION, T_CONST], true);
            $kelas = $nextT === T_DOUBLE_COLON || in_array($prevT, [T_NEW, T_INSTANCEOF], true);
            if (!$blokir && $kelas) {
                $hasil .= $peta[$tok[1]];
                $GLOBALS['jumlahGanti']++;
                continue;
            }
        }
        $hasil .= is_array($tok) ? $tok[1] : $tok;
    }
    return $hasil;
}

function punyaStringMultiBaris(string $kode): bool
{
    foreach (token_get_all("<?php\n" . $kode) as $tok) {
        if (is_array($tok) && in_array($tok[0], [T_START_HEREDOC, T_ENCAPSED_AND_WHITESPACE, T_CONSTANT_ENCAPSED_STRING], true)
            && str_contains($tok[1], "\n")) {
            return true;
        }
    }
    return false;
}

/** Hasilkan kode file (sudah di-rename, require sudah di-inline) tanpa baris use. */
function proses(string $file, string $root, array $petaGlobal): string
{
    $kode = bacaBersih($file);
    $use = bacaUse($kode);
    $kode = preg_replace(USE_RE, '', $kode);
    // peta ganti-nama khusus file ini: alias lokal => alias final (hanya yang bentrok)
    $peta = [];
    foreach ($use as $alias => $fq) {
        $final = $petaGlobal[$fq] ?? null;
        if ($final !== null && $final !== $alias) {
            $peta[$alias] = $final;
        }
    }
    $kode = gantiRujukan($kode, $peta);
    $kode = preg_replace_callback(REQUIRE_RE, function ($m) use ($file, $root, $petaGlobal) {
        $anak = dirname($file) . '/' . $m[3];
        $rel = ltrim(substr($anak, strlen($root)), '/');
        $isi = trim(proses($anak, $root, $petaGlobal), "\n");
        $ind = $m[1];
        if ($ind !== '' && !punyaStringMultiBaris($isi)) {
            $isi = preg_replace('/^(?=[^\n])/m', $ind, $isi);
        }
        $catatan = isset($m[4]) && $m[4] !== '' ? ' — ' . trim(substr($m[4], 2)) : '';
        return "{$ind}// ▼ MULAI routes/{$rel}{$catatan}\n{$isi}\n{$ind}// ▲ SELESAI routes/{$rel}";
    }, $kode);
    return $kode;
}

// ── 1. kumpulkan semua file + use ────────────────────────────────────────────
$entri = [
    'api' => ["$routes/api/index.php"],
    'web' => ["$routes/web/index.php", "$routes/web/superadmin.php"],
];
$semua = [];
foreach ($entri as $daftar) {
    foreach ($daftar as $f) {
        if (!is_file($f)) {
            fwrite(STDERR, "Tidak ada: $f\n");
            exit(1);
        }
        kumpulkan($f, $semua);
    }
}

// ── 2. cari bentrok & tetapkan alias ────────────────────────────────────────
function petaUntuk(array $files, array $semua): array
{
    $byAlias = [];
    foreach ($files as $f) {
        foreach ($semua[$f] as $alias => $fq) {
            $byAlias[$alias][$fq] = true;
        }
    }
    $dipakai = [];
    foreach ($byAlias as $alias => $fqs) {
        if (count($fqs) === 1) {
            $dipakai[$alias] = true;
        }
    }
    $peta = []; // fq => alias final (hanya untuk yang bentrok)
    foreach ($byAlias as $alias => $fqs) {
        if (count($fqs) < 2) {
            continue;
        }
        foreach (array_keys($fqs) as $fq) {
            $a = namaAlias($alias, $fq, array_keys($fqs), $dipakai);
            $dipakai[$a] = true;
            $peta[$fq] = $a;
        }
    }
    return $peta;
}

function filesDari(array $mulai, array $semua): array
{
    $hasil = [];
    $tambah = function (string $f) use (&$tambah, &$hasil, $semua) {
        $hasil[$f] = true;
        $kode = bacaBersih($f);
        if (preg_match_all(REQUIRE_RE, $kode, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $tambah(dirname($f) . '/' . $x[3]);
            }
        }
    };
    foreach ($mulai as $f) {
        $tambah($f);
    }
    return array_keys($hasil);
}

$GLOBALS['jumlahGanti'] = 0;
$laporan = [];
foreach ($entri as $nama => $daftar) {
    $files = filesDari($daftar, $semua);
    $peta = petaUntuk($files, $semua);

    // use gabungan (alias final)
    $uses = [];
    foreach ($files as $f) {
        foreach ($semua[$f] as $alias => $fq) {
            $final = $peta[$fq] ?? $alias;
            $uses[$fq . '|' . $final] = [$fq, $final];
        }
    }
    uasort($uses, fn ($a, $b) => strcasecmp($a[0], $b[0]));
    $barisUse = [];
    foreach ($uses as [$fq, $final]) {
        $short = basename(str_replace('\\', '/', $fq));
        $barisUse[] = $final === $short ? "use $fq;" : "use $fq as $final;";
    }

    $badan = [];
    foreach ($daftar as $i => $f) {
        $rel = ltrim(substr($f, strlen($routes)), '/');
        $isi = trim(proses($f, $routes, $peta), "\n");
        if ($i > 0) {
            $isi = "// ▼ MULAI routes/{$rel}\n{$isi}\n// ▲ SELESAI routes/{$rel}";
        }
        $badan[] = $isi;
    }
    $badan = implode("\n\n", $badan);
    $badan = preg_replace("/\n{3,}/", "\n\n", $badan);

    $sumber = implode(', ', array_map(fn ($f) => 'routes/' . ltrim(substr($f, strlen($routes)), '/'), $daftar));
    $kepala = "<?php\n\n/*\n| Digabung otomatis dari {$sumber}\n| (beserta semua berkas yang di-require-nya) oleh tools/gabung_route.php.\n"
        . "| Penanda \"MULAI/SELESAI\" menunjukkan asal tiap potongan. Urutan = urutan require lama (penting untuk pencocokan rute).\n*/\n\n";
    $final = $kepala . implode("\n", $barisUse) . "\n\n" . $badan . "\n";
    file_put_contents("$out/$nama.php", $final);
    $laporan[] = sprintf("%s.php: %d file digabung, %d use, %d alias bentrok, %d baris",
        $nama, count($files), count($barisUse), count($peta), substr_count($final, "\n"));
    foreach ($peta as $fq => $a) {
        $laporan[] = "    alias: $a  <= $fq";
    }
}
echo implode("\n", $laporan), "\nRujukan kelas yang diganti ke alias: {$GLOBALS['jumlahGanti']}\n";
