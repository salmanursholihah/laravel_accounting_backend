{{--
    Layout panel Web (sesudah login dan perusahaan aktif dipilih). Tampilan mengikuti prototipe terpadu:
    rail ikon di kiri, panel fitur yang terbuka dari rail, top bar berisi pencarian fitur.
    Section: title (judul halaman), content. Variabel bersama dari middleware company.web: $activeCompany, $activeRole.
--}}
@php $brand = \App\Services\Platform\Branding\PlatformBranding::get(); @endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Beranda') - {{ $brand['nama'] }}</title>
    @include('layouts.partials.styles')
    @include('layouts.partials.styles-kasira')
    @include('layouts.partials.branding')
    <style>.rolechip{display:inline-block;border-radius:20px;padding:0 9px;font-weight:700;font-size:11px;background:var(--gb);color:var(--mut)}.rc-owner{background:var(--ac);color:#3a2600}.rc-admin{background:var(--mb);color:var(--m)}.rc-akuntan{background:var(--tb);color:var(--t)}.rc-kasir{background:var(--kb);color:var(--k)}.rc-gudang{background:var(--lb);color:var(--l)}.rc-purchasing{background:var(--wb);color:var(--wt)}</style>
    @stack('styles')
</head>
<body>
<div class="app">
    @include('layouts.partials.sidebar')
    <div class="main">
        <header class="top">
            <a class="co" href="{{ route('web.company.choose') }}" title="Ganti perusahaan">
                <i>{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($activeCompany->nama, 0, 2)) }}</i><span>{{ $activeCompany->nama }}</span> &#9662;
            </a>
            <h1>@yield('title', 'Beranda')</h1>
            <div class="sr">
                <input id="q" type="search" placeholder="Cari fitur" aria-label="Cari fitur" autocomplete="off">
                <kbd>Ctrl K</kbd>
                <div class="dd" id="dd"></div>
            </div>
            <div class="r">
                @include('layouts.partials.bell')
                <button type="button" class="ib" id="tema" aria-label="Ganti tema">&#9680;</button>
                <div class="av">
                    <i>{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(auth()->user()->name, 0, 1)) }}</i>
                    <div><b>{{ auth()->user()->name }}</b><small><span class="rolechip rc-{{ \Illuminate\Support\Str::slug($activeRole ?? 'x') }}">{{ $activeRole ?? '' }}</span></small></div>
                </div>
                <a class="btn btn-sm" href="{{ route('web.security.index') }}">Keamanan</a>
                <form method="POST" action="{{ route('web.logout') }}" class="inline">
                    @csrf
                    <button type="submit" class="btn btn-sm">Keluar</button>
                </form>
            </div>
        </header>
        <main class="page">
            @include('layouts.partials.platform-banner')
            @include('layouts.partials.alerts')
            @yield('content')
        </main>
    </div>
</div>
<script>
    /* Hanya interaksi tampilan (buka/tutup panel, cari menu, tema). Tidak ada permintaan data ke API. */
    (function () {
        var fly = document.getElementById('fly'), scrim = document.getElementById('scrim');
        function tutup() { fly.classList.remove('open'); scrim.classList.remove('on'); }
        function buka(id, tombol) {
            document.querySelectorAll('.fpane').forEach(function (p) { p.classList.toggle('on', p.id === id); });
            document.querySelectorAll('.rail .rb').forEach(function (b) { b.classList.toggle('on', b === tombol); });
            fly.classList.add('open'); scrim.classList.add('on');
        }
        document.querySelectorAll('.rail .rb[data-pane]').forEach(function (b) {
            b.addEventListener('click', function () {
                if (fly.classList.contains('open') && document.getElementById(b.dataset.pane).classList.contains('on')) { tutup(); return; }
                buka(b.dataset.pane, b);
            });
        });
        scrim.addEventListener('click', tutup);

        var q = document.getElementById('q'), dd = document.getElementById('dd');
        var daftar = Array.prototype.map.call(document.querySelectorAll('.fpane .fc'), function (a) {
            return { n: a.textContent.trim(), h: a.getAttribute('href'), m: a.closest('.fpane').querySelector('h2').textContent };
        });
        q.addEventListener('input', function () {
            var v = q.value.toLowerCase().trim();
            if (!v) { dd.style.display = 'none'; return; }
            var hasil = daftar.filter(function (f) { return f.n.toLowerCase().indexOf(v) !== -1; }).slice(0, 10);
            dd.innerHTML = '';
            if (!hasil.length) { var e = document.createElement('div'); e.className = 'empty'; e.textContent = 'Tidak ditemukan'; dd.appendChild(e); }
            hasil.forEach(function (f) {
                var a = document.createElement('a'); a.href = f.h; a.textContent = f.n;
                var s = document.createElement('small'); s.textContent = f.m; a.appendChild(s); dd.appendChild(a);
            });
            dd.style.display = 'block';
        });
        document.addEventListener('click', function (e) { if (!e.target.closest('.sr')) dd.style.display = 'none'; });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { tutup(); dd.style.display = 'none'; }
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') { e.preventDefault(); q.focus(); }
        });

        document.getElementById('tema').addEventListener('click', function () {
            var r = document.documentElement;
            var gelap = r.dataset.theme === 'dark' || (!r.dataset.theme && matchMedia('(prefers-color-scheme:dark)').matches);
            r.dataset.theme = gelap ? 'light' : 'dark';
            try { localStorage.setItem('kasira-tema', r.dataset.theme); } catch (e) {}
        });
    })();
</script>
@stack('scripts')
</body>
</html>
