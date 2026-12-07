{{-- Layout halaman tanpa menu (login, pilih perusahaan, 2FA, lupa sandi). Section: title, content.
     Opsional: @section('switch','tenant'|'platform') menampilkan pilihan "Perusahaan | Super Admin". --}}
@php $brand = \App\Services\Platform\Branding\PlatformBranding::get(); $mode = trim($__env->yieldContent('switch')); @endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Masuk') - {{ $brand['nama'] }}</title>
    @include('layouts.partials.styles')
    @include('layouts.partials.branding')
    <style>
        .au{min-height:100%;display:grid;grid-template-columns:minmax(0,1.05fr) minmax(0,1fr)}
        .au-l{position:relative;overflow:hidden;background:linear-gradient(155deg,var(--rail),var(--rail2));color:#fff;padding:40px 48px;display:flex;flex-direction:column;justify-content:space-between}
        .au-l::before,.au-l::after{content:"";position:absolute;border-radius:50%;background:var(--ac);opacity:.14;filter:blur(2px);animation:au-f 9s ease-in-out infinite}
        .au-l::before{width:340px;height:340px;right:-90px;top:-80px}.au-l::after{width:220px;height:220px;left:-60px;bottom:60px;animation-delay:-4s;background:var(--pri)}
        @keyframes au-f{50%{transform:translateY(22px) scale(1.05)}}
        .au-l>*{position:relative;z-index:1}
        .au-l .bm{font-size:19px;color:#fff}.au-l .bm b{color:#fff}
        .au-l h2{font-size:30px;line-height:1.2;margin:0 0 12px;color:#fff}
        .au-l p{margin:0;color:#BFD6CF;max-width:30rem}
        .au-chips{display:flex;flex-wrap:wrap;gap:8px;margin-top:20px}
        .au-chips span{border:1px solid rgba(255,255,255,.22);border-radius:20px;padding:4px 12px;font-size:12.5px;font-weight:600;background:rgba(255,255,255,.07);transition:.2s}
        .au-chips span.on{background:var(--ac);border-color:var(--ac);color:#3a2600}
        .au-r{display:flex;flex-direction:column;align-items:center;justify-content:center;padding:28px;position:relative}
        .au-top{position:absolute;top:18px;left:24px;right:24px;display:flex;justify-content:space-between;font-size:13px;font-weight:600}
        .au-box{width:100%;max-width:25rem}
        .au-sw{display:grid;grid-template-columns:1fr 1fr;gap:4px;padding:4px;background:var(--gb);border-radius:12px;margin-bottom:20px}
        .au-sw a{text-align:center;padding:8px 6px;border-radius:9px;font-weight:700;color:var(--mut);font-size:13.5px}
        .au-sw a.on{background:var(--sf);color:var(--ink);box-shadow:0 2px 8px rgba(0,0,0,.12)}
        .au-box h1{font-size:24px;margin-bottom:4px}.au-sub{color:var(--mut);margin:0 0 18px}
        .au-box .card{max-width:none;padding:22px;box-shadow:0 10px 30px rgba(0,0,0,.07)}
        .au-pw{position:relative}.au-pw input{width:100%;padding-right:62px}
        .au-pw button{position:absolute;right:6px;top:50%;transform:translateY(-50%);border:0;background:none;color:var(--pri);font-weight:700;font-size:12.5px;padding:4px 8px}
        .au-caps{display:none;color:var(--wt);background:var(--wb);border-radius:8px;padding:5px 10px;font-size:12.5px;font-weight:600;margin:-4px 0 10px}
        .au-box .btn-brand[disabled]{opacity:.7;cursor:progress}
        .mode-platform .au-l{background:linear-gradient(155deg,#101418,#1c2530)}
        .mode-platform .au-tag{display:inline-block;background:var(--ac);color:#3a2600;border-radius:6px;padding:2px 9px;font-size:11px;font-weight:800;letter-spacing:.06em;margin-bottom:10px}
        @media(max-width:900px){.au{grid-template-columns:1fr}.au-l{display:none}.au-r{padding-top:64px}}
    </style>
</head>
<body class="{{ $mode === 'platform' ? 'mode-platform' : '' }}">
<div class="au">
    <aside class="au-l">
        <div class="bm brand">@include('layouts.partials.brand-mark')</div>
        <div>
            @if ($mode === 'platform')<span class="au-tag">AREA PLATFORM</span>
            <h2>Kendali platform, tanpa menyentuh data keuangan.</h2>
            <p>Kelola perusahaan, paket, keamanan, dan kesehatan sistem. Akses dilindungi daftar IP dan verifikasi dua langkah.</p>
            @else
            <h2>Satu aplikasi untuk seluruh tim keuangan Anda.</h2>
            <p>Masuk sesuai peran. Menu dan hak akses menyesuaikan otomatis.</p>
            <div class="au-chips" id="au-chips"><span>Owner</span><span>Admin</span><span>Akuntan</span><span>Kasir</span><span>Gudang</span><span>Purchasing</span></div>
            @endif
        </div>
        <small style="color:#8FB3A8">&copy; {{ date('Y') }} {{ $brand['nama'] }}</small>
    </aside>
    <main class="au-r">
        <div class="au-top"><a href="{{ route('landing') }}">&larr; Beranda</a><button type="button" class="ib" id="au-tema" aria-label="Ganti tema">&#9680;</button></div>
        <div class="au-box">
            <div class="brand" style="margin-bottom:14px">@include('layouts.partials.brand-mark')</div>
            <div class="card">
                @include('layouts.partials.alerts')
                @yield('content')
            </div>
        </div>
    </main>
</div>
<script>
(function () {
    var r = document.documentElement;
    document.getElementById('au-tema').addEventListener('click', function () {
        var g = r.dataset.theme === 'dark' || (!r.dataset.theme && matchMedia('(prefers-color-scheme:dark)').matches);
        r.dataset.theme = g ? 'light' : 'dark';
        try { localStorage.setItem('kasira-tema', r.dataset.theme); } catch (e) {}
    });
    document.querySelectorAll('input[type=password]').forEach(function (i) {
        var w = document.createElement('div'); w.className = 'au-pw';
        i.parentNode.insertBefore(w, i); w.appendChild(i);
        var b = document.createElement('button'); b.type = 'button'; b.textContent = 'Lihat';
        b.addEventListener('click', function () { var s = i.type === 'password'; i.type = s ? 'text' : 'password'; b.textContent = s ? 'Sembunyi' : 'Lihat'; });
        w.appendChild(b);
        var c = document.createElement('div'); c.className = 'au-caps'; c.textContent = 'Caps Lock aktif';
        w.parentNode.insertBefore(c, w.nextSibling);
        i.addEventListener('keyup', function (e) { c.style.display = e.getModifierState && e.getModifierState('CapsLock') ? 'block' : 'none'; });
    });
    document.querySelectorAll('form').forEach(function (f) {
        f.addEventListener('submit', function () {
            var b = f.querySelector('button[type=submit].btn-brand');
            if (b) setTimeout(function () { b.disabled = true; b.textContent = 'Memproses...'; }, 0);
        });
    });
    var ch = document.querySelectorAll('#au-chips span'), n = 0;
    if (ch.length) setInterval(function () { ch.forEach(function (c, k) { c.classList.toggle('on', k === n % ch.length); }); n++; }, 1400);
})();
</script>
</body>
</html>
