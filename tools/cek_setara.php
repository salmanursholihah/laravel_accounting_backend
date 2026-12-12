<?php
/**
 * Bandingkan rute versi lama (modular) dengan versi gabungan TANPA butuh aplikasi Laravel/DB.
 * Facade Route diganti perekam: setiap rute dicatat lengkap dengan konteks grupnya
 * (awalan URL, awalan nama, middleware, where) dan semua pemanggilan berantai (->name, ->middleware, ...).
 *
 * Pemakaian:
 *   php tools/cek_setara.php <routes lama> <folder berisi web.php & api.php baru>
 * Contoh:
 *   php tools/cek_setara.php routes storage/route-gabungan
 *
 * Hasil: SAMA (kode keluar 0) atau daftar perbedaan pertama (kode keluar 1).
 * Ini pelengkap, bukan pengganti, php artisan route:list di aplikasi sungguhan.
 */

namespace {
    if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
        if ($argc < 3) {
            fwrite(STDERR, "Pemakaian: php cek_setara.php <routes lama> <folder web.php & api.php baru>\n");
            exit(2);
        }
    }

    /** Data layar palsu: nilai apa pun, yang penting sama di sisi lama dan baru. */
    class LooseScreen implements \ArrayAccess, \IteratorAggregate
    {
        public function offsetExists(mixed $o): bool { return true; }
        public function offsetGet(mixed $o): mixed
        {
            return in_array($o, ['actions', 'items', 'lines'], true) ? ['a1' => 'x', 'a2' => 'y'] : "v_$o";
        }
        public function offsetSet(mixed $o, mixed $v): void {}
        public function offsetUnset(mixed $o): void {}
        public function getIterator(): \Iterator { return new \ArrayIterator(['a1' => 'x', 'a2' => 'y']); }
    }

    spl_autoload_register(function (string $c) {
        if (!str_starts_with($c, 'App\\')) {
            return;
        }
        $p = strrpos($c, '\\');
        $ns = substr($c, 0, $p);
        $n = substr($c, $p + 1);
        eval("namespace $ns; class $n {
            const RESOURCES = ['a' => [0, 0, 'fa'], 'b' => [0, 0, 'fb']];
            const REPORTS = ['r1' => ['fitur' => 'f1'], 'r2' => ['fitur' => 'f2']];
            const FITUR = 'fx';
            public static function all() { return ['a' => new \\LooseScreen, 'b' => new \\LooseScreen]; }
        }");
    });
}

namespace Illuminate\Support\Facades {
    class Route
    {
        public static array $stack = [];
        public static array $out = [];

        public static function reset(): void
        {
            self::$stack = [['prefix' => '', 'name' => '', 'mw' => [], 'nomw' => [], 'where' => [], 'ctl' => null, 'domain' => null, 'misc' => []]];
            self::$out = [];
        }

        public static function ctx(): array { return self::$stack[count(self::$stack) - 1]; }

        public static function __callStatic($m, $a)
        {
            if (in_array($m, ['get', 'post', 'put', 'patch', 'delete', 'options', 'any', 'match', 'redirect', 'permanentRedirect',
                'view', 'fallback', 'resource', 'apiResource', 'singleton', 'apiSingleton'], true)) {
                return new RouteDef($m, $a);
            }
            return (new Builder())->__call($m, $a);
        }
    }

    function norm($v)
    {
        if ($v instanceof \Closure) {
            return '{closure}';
        }
        if (is_array($v)) {
            return array_map(__NAMESPACE__ . '\\norm', $v);
        }
        if (is_object($v)) {
            return 'obj:' . get_class($v);
        }
        return $v;
    }

    class Builder
    {
        private array $attrs = [];

        public function __call($m, $a)
        {
            if ($m === 'group') {
                $c = Route::ctx();
                foreach ($this->attrs as [$k, $v]) {
                    switch ($k) {
                        case 'prefix': $c['prefix'] = trim($c['prefix'] . '/' . trim($v[0], '/'), '/'); break;
                        case 'name': $c['name'] .= $v[0]; break;
                        case 'middleware': $c['mw'] = array_merge($c['mw'], is_array($v[0]) ? $v[0] : $v); break;
                        case 'withoutMiddleware': $c['nomw'] = array_merge($c['nomw'], is_array($v[0]) ? $v[0] : $v); break;
                        case 'where': $c['where'] = array_merge($c['where'], is_array($v[0]) ? $v[0] : [$v[0] => $v[1] ?? null]); break;
                        case 'controller': $c['ctl'] = $v[0]; break;
                        case 'domain': $c['domain'] = $v[0]; break;
                        default: $c['misc'][] = [$k, norm($v)];
                    }
                }
                Route::$stack[] = $c;
                $g = $a[0];
                if ($g instanceof \Closure) {
                    $g();
                } else {
                    require $g;
                }
                array_pop(Route::$stack);
                return null;
            }
            $this->attrs[] = [$m, $a];
            return $this;
        }
    }

    class RouteDef
    {
        public array $rec;

        public function __construct(string $m, array $a)
        {
            $this->rec = ['ctx' => Route::ctx(), 'm' => $m, 'args' => norm($a), 'chain' => []];
            Route::$out[] = $this;
        }

        public function __call($m, $a)
        {
            $this->rec['chain'][] = [$m, norm($a)];
            return $this;
        }
    }

    function rekam(array $berkas, string $bungkus): array
    {
        Route::reset();
        $grup = new Builder();
        $grup = $bungkus === 'api' ? (new Builder())->__call('prefix', ['api'])->__call('middleware', ['api']) : (new Builder())->__call('middleware', ['web']);
        foreach ($berkas as $f) {
            $grup->__call('group', [$f]);
        }
        return array_map(fn ($d) => json_encode($d->rec, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), Route::$out);
    }
}

namespace {
    use function Illuminate\Support\Facades\rekam;

    if (PHP_SAPI === 'cli' && isset($argv[0]) && realpath($argv[0]) === __FILE__) {
        [$lama, $baru] = [rtrim($argv[1], '/\\'), rtrim($argv[2], '/\\')];
        $pasangan = [
            'api' => [[$lama . '/api/index.php'], [$baru . '/api.php']],
            'web' => [[$lama . '/web/index.php', $lama . '/web/superadmin.php'], [$baru . '/web.php']],
        ];
        $beda = 0;
        foreach ($pasangan as $nama => [$a, $b]) {
            foreach (array_merge($a, $b) as $f) {
                if (!is_file($f)) {
                    fwrite(STDERR, "Tidak ada: $f\n");
                    exit(2);
                }
            }
            $ra = rekam($a, $nama);
            $rb = rekam($b, $nama);
            echo sprintf("%s: lama %d rute, baru %d rute\n", strtoupper($nama), count($ra), count($rb));
            $n = max(count($ra), count($rb));
            $selisih = 0;
            for ($i = 0; $i < $n; $i++) {
                if (($ra[$i] ?? null) !== ($rb[$i] ?? null)) {
                    if (++$selisih <= 5) {
                        echo "  BEDA di urutan #$i\n    lama: " . ($ra[$i] ?? '(tidak ada)') . "\n    baru: " . ($rb[$i] ?? '(tidak ada)') . "\n";
                    }
                }
            }
            if ($selisih) {
                echo "  total perbedaan $nama: $selisih\n";
                $beda += $selisih;
            } else {
                echo "  SAMA (URI, nama, middleware, where, aksi, dan urutan identik)\n";
            }
        }
        exit($beda ? 1 : 0);
    }
}
