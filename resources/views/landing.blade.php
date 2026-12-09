{{-- Landing page publik "/". Isi diatur Super Admin (/platform/halaman-depan) lewat LandingContent; angka dan paket diambil dari data nyata. --}}
@php
    use App\Services\Platform\Landing\LandingContent as LC;
    $brand = \App\Services\Platform\Branding\PlatformBranding::get();
    $u = $c['umum']['isi']; $h = $c['hero']['isi'];
    $L = fn ($x) => LC::link($x);
    $tampil = fn ($x) => $open || LC::link($x) !== LC::REGISTER_PATH; // tautan daftar disembunyikan saat pendaftaran ditutup
    $daftarUrl = $open ? route('web.register') : route('web.login');
    $on = fn ($k) => in_array($k, $urutan, true);
    $nav = array_filter(['fitur' => 'Fitur', 'peran' => 'Peran', 'keamanan' => 'Keamanan', 'harga' => 'Harga', 'faq' => 'FAQ'], fn ($l, $k) => $on($k), ARRAY_FILTER_USE_BOTH);
    $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
    $wa = preg_replace('/\D+/', '', (string) ($u['wa_kontak'] ?? ''));
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $brand['nama'] }} - {{ $u['judul_halaman'] }}</title>
<meta name="description" content="{{ $u['deskripsi_meta'] }}">
<meta property="og:title" content="{{ $brand['nama'] }} - {{ $u['judul_halaman'] }}"><meta property="og:description" content="{{ $u['deskripsi_meta'] }}"><meta property="og:type" content="website">
@include('layouts.partials.styles')
@include('layouts.partials.branding')
<style>
html{scroll-behavior:smooth;height:auto;scroll-padding-top:74px}body{height:auto}
.w{max-width:70rem;margin:0 auto;padding:0 22px}
nav.lp{position:sticky;top:0;z-index:50;background:color-mix(in srgb,var(--sf) 86%,transparent);backdrop-filter:blur(12px);border-bottom:1px solid var(--ln)}
nav.lp .w{display:flex;align-items:center;gap:20px;height:64px}nav.lp .brand{font-size:19px;margin-right:auto}
nav.lp a.l{color:var(--mut);font-weight:600}nav.lp a.l:hover{color:var(--ink)}
.hero{position:relative;overflow:hidden;padding:72px 0 56px;background:radial-gradient(900px 420px at 88% -12%,color-mix(in srgb,var(--pri) 26%,transparent),transparent),radial-gradient(600px 300px at -5% 30%,color-mix(in srgb,var(--ac) 18%,transparent),transparent)}
.hero .w{display:grid;grid-template-columns:1.05fr 1fr;gap:48px;align-items:center}
.pill{display:inline-block;background:var(--okb);color:var(--ok);border-radius:20px;padding:4px 13px;font-weight:700;font-size:12.5px;margin-bottom:16px}
.hero h1{font-size:50px;line-height:1.07;letter-spacing:-.025em;margin-bottom:16px}.hero h1 em{font-style:normal;color:var(--pri);background:linear-gradient(transparent 68%,color-mix(in srgb,var(--ac) 38%,transparent) 68%)}
.hero p.lead{font-size:17.5px;color:var(--mut);max-width:32rem;margin:0 0 26px}
.cta{display:flex;gap:10px;flex-wrap:wrap}.cta .btn{padding:12px 22px;font-size:15px;border-radius:12px}
.note{color:var(--mut);font-size:13px;margin:14px 0 0}
.mock{position:relative;background:var(--sf);border:1px solid var(--ln);border-radius:20px;padding:16px 18px 18px;box-shadow:0 30px 70px rgba(0,0,0,.16);transform:perspective(1200px) rotateY(-6deg) rotateX(2deg);transition:.4s}.mock:hover{transform:none}
.mock .dots{display:flex;gap:6px;margin-bottom:10px}.mock .dots i{width:10px;height:10px;border-radius:50%;background:var(--ln)}
.mock .tag{position:absolute;right:16px;top:12px;font-size:11px;color:var(--mut)}
.mk{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:8px 0 14px}.mk div{background:var(--bg);border-radius:12px;padding:10px 12px}
.mk small{color:var(--mut);font-weight:600}.mk b{display:block;font-size:21px}
.bars{display:flex;align-items:flex-end;gap:7px;height:110px}.bars i{flex:1;border-radius:6px 6px 0 0;background:var(--pri);height:0;transition:height 1s cubic-bezier(.2,.8,.2,1)}.bars i:nth-child(even){background:var(--ac)}
.fl{position:absolute;background:var(--sf);border:1px solid var(--ln);border-radius:12px;padding:8px 12px;font-size:12.5px;font-weight:700;box-shadow:0 10px 30px rgba(0,0,0,.14);animation:fl 6s ease-in-out infinite}.fl.a{left:-22px;bottom:34px}.fl.b{right:-14px;top:70px;animation-delay:-3s}.fl span{color:var(--ok)}
@keyframes fl{50%{transform:translateY(-8px)}}
.strip{border-block:1px solid var(--ln);background:var(--sf)}.strip .w{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));text-align:center;padding-block:24px;gap:14px}
.strip b{display:block;font-size:32px;color:var(--pri)}.strip span{color:var(--mut);font-weight:600}
section.s{padding:68px 0}section.s h2{font-size:31px;margin-bottom:6px;letter-spacing:-.01em}section.s .sub{color:var(--mut);margin:0 0 28px;max-width:38rem}
.alt{background:var(--sf);border-block:1px solid var(--ln)}
.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:16px}
.tabs button,.rl button{border:1px solid var(--ln);background:var(--sf);border-radius:10px;padding:7px 14px;font-weight:700;color:var(--mut)}
.tabs button.on,.rl button.on{background:var(--pri);border-color:var(--pri);color:#fff}
.pn{background:var(--sf);border:1px solid var(--ln);border-radius:16px;padding:22px;min-height:150px}
.alt .pn{background:var(--bg)}
.pn h3{font-size:18px}.pn p{color:var(--mut);margin:0 0 12px}.chips{display:flex;flex-wrap:wrap;gap:8px}
.chips span{background:var(--bg);border:1px solid var(--ln);border-radius:20px;padding:4px 12px;font-weight:600;font-size:13px}.alt .chips span{background:var(--sf)}
.rl{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:16px}
.mg{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px;margin-top:14px}
.mg div{border-radius:12px;padding:10px 12px;border:1px solid var(--ln);background:var(--sf);transition:.25s}.mg small{display:block;font-weight:700;font-size:11.5px}
.mg .f{background:var(--okb);border-color:var(--ok);color:var(--ok)}.mg .s{background:var(--bl);border-color:var(--blt);color:var(--blt)}.mg .v{background:var(--wb);border-color:var(--wt);color:var(--wt)}.mg .n{opacity:.45}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:16px}
.grid .card h3{font-size:16px;margin-bottom:6px}.grid .card p{margin:0;color:var(--mut)}
.step .no{width:38px;height:38px;border-radius:12px;background:var(--pri);color:#fff;display:grid;place-items:center;font-weight:800;margin-bottom:12px}
.sec .ic{width:38px;height:38px;border-radius:12px;background:var(--okb);color:var(--ok);display:grid;place-items:center;font-weight:800;margin-bottom:12px}
.price{display:flex;flex-direction:column;gap:6px;position:relative}.price.hl{border:2px solid var(--pri);box-shadow:0 18px 44px color-mix(in srgb,var(--pri) 20%,transparent)}
.price .bd{position:absolute;top:-11px;right:16px;background:var(--pri);color:#fff;border-radius:20px;padding:2px 11px;font-size:11.5px;font-weight:700}
.price .rp{font-size:30px;font-weight:800;letter-spacing:-.02em}.price .rp small{font-size:13px;color:var(--mut);font-weight:600}
.price ul{list-style:none;margin:8px 0 14px;padding:0;display:grid;gap:7px}.price li{color:var(--mut)}.price li::before{content:"\2713";color:var(--ok);font-weight:800;margin-right:8px}
.price .btn{margin-top:auto;justify-content:center}
.quote p{font-size:15.5px;color:var(--ink);margin:0 0 14px}.quote b{display:block}.quote small{color:var(--mut)}
details{background:var(--sf);border:1px solid var(--ln);border-radius:12px;padding:13px 16px;margin-bottom:8px}summary{font-weight:700;cursor:pointer}details p{color:var(--mut);margin:8px 0 0}
.band{background:linear-gradient(135deg,var(--rail),color-mix(in srgb,var(--pri) 70%,var(--rail)));color:#fff;border-radius:22px;padding:44px 36px;text-align:center}
.band h2{color:#fff;font-size:30px;margin-bottom:8px}.band p{color:#D4E6E0;margin:0 auto 22px;max-width:34rem}.band .btn{background:var(--ac);border-color:var(--ac);color:#3a2600;padding:12px 26px;font-size:15px;border-radius:12px;font-weight:800}
footer{border-top:1px solid var(--ln);padding:28px 0;color:var(--mut)}footer .w{display:flex;justify-content:space-between;gap:14px;flex-wrap:wrap;align-items:center}footer .ln{display:flex;gap:16px;flex-wrap:wrap}
.rv{opacity:0;transform:translateY(18px);transition:.6s}.rv.in{opacity:1;transform:none}
@media(max-width:860px){.hero{padding:44px 0 36px}.hero .w{grid-template-columns:1fr}.hero h1{font-size:35px}nav.lp a.l{display:none}.mock{transform:none}.fl{display:none}.band{padding:34px 20px}}
@media(prefers-reduced-motion:reduce){.rv{opacity:1;transform:none}.bars i,.fl{transition:none;animation:none}}
</style>
</head>
<body>
@if (! empty($pratinjau))
<div style="background:#101418;color:#fff;padding:8px 16px;font-size:13px;text-align:center"><b>Pratinjau Super Admin.</b> Tombol Masuk akan mengeluarkan sesi platform Anda. Untuk mencoba alur pengunjung sungguhan, buka halaman ini di jendela privat. &middot; <a href="{{ route('sa.landing.index') }}" style="color:var(--ac)">Kembali ke editor</a></div>
@endif
<nav class="lp"><div class="w">
    <div class="brand">@include('layouts.partials.brand-mark')</div>
    @foreach ($nav as $k => $label)<a class="l" href="#{{ $k }}">{{ $label }}</a>@endforeach
    <button type="button" class="ib" id="tm" aria-label="Ganti tema">&#9680;</button>
    <a class="btn" href="{{ route('web.login') }}">Masuk</a>
    @if ($open)<a class="btn btn-brand" href="{{ route('web.register') }}">Daftar</a>@endif
</div></nav>

<header class="hero"><div class="w">
    <div>
        @if ($h['lencana'])<span class="pill">{{ $h['lencana'] }}</span>@endif
        <h1>{{ LC::em($h['judul']) }}</h1>
        @if ($h['sub'])<p class="lead">{{ $h['sub'] }}</p>@endif
        <div class="cta">
            @if ($h['cta1_teks'] && $tampil($h['cta1_link']))<a class="btn btn-brand" href="{{ $L($h['cta1_link']) }}">{{ $h['cta1_teks'] }}</a>@endif
            @if ($h['cta2_teks'] && $tampil($h['cta2_link']))<a class="btn" href="{{ $L($h['cta2_link']) }}">{{ $h['cta2_teks'] }}</a>@endif
        </div>
        @if ($h['catatan'] && $open)<p class="note">{{ $h['catatan'] }}</p>@endif
    </div>
    @if ($h['mock_tampil'])
    <div class="mock" aria-hidden="true">
        <div class="dots"><i></i><i></i><i></i></div><div class="tag">Contoh tampilan</div>
        <div class="mk"><div><small>Kas & Bank</small><b data-n="248">0</b></div><div><small>Faktur terbit</small><b data-n="36">0</b></div></div>
        <div class="bars" id="bars"></div>
        <div class="fl a">Jurnal terposting <span>&#10003;</span></div><div class="fl b">Periode terkunci <span>&#128274;</span></div>
    </div>
    @endif
</div></header>

@foreach ($urutan as $k)
@php $i = $c[$k]['isi']; @endphp
@switch($k)

@case('stats')
@if (! empty($i['daftar']))
<div class="strip"><div class="w">
    @foreach ($i['daftar'] as $r)<div><b data-n="{{ (int) $r['angka'] }}" data-p="{{ $r['akhiran'] }}">0</b><span>{{ $r['label'] }}</span></div>@endforeach
</div></div>
@endif
@break

@case('fitur')
<section class="s" id="fitur"><div class="w rv">
    <h2>{{ $i['judul'] }}</h2>@if ($i['sub'])<p class="sub">{{ $i['sub'] }}</p>@endif
    <div class="tabs" id="tabs"></div><div class="pn" id="pn"></div>
</div></section>
@break

@case('langkah')
<section class="s alt" id="langkah"><div class="w rv">
    <h2>{{ $i['judul'] }}</h2>@if ($i['sub'])<p class="sub">{{ $i['sub'] }}</p>@endif
    <div class="grid">@foreach ($i['daftar'] ?? [] as $n => $r)<div class="card step"><div class="no">{{ $n + 1 }}</div><h3>{{ $r['judul'] }}</h3><p>{{ $r['teks'] }}</p></div>@endforeach</div>
</div></section>
@break

@case('peran')
<section class="s" id="peran"><div class="w rv">
    <h2>{{ $i['judul'] }}</h2>@if ($i['sub'])<p class="sub">{{ $i['sub'] }}</p>@endif
    <div class="rl" id="rl"></div><div class="pn"><h3 id="rn"></h3><p id="rd"></p>
        <div class="chips" style="margin-bottom:0"><span style="background:var(--okb);color:var(--ok)">Penuh</span><span style="background:var(--bl);color:var(--blt)">Sebagian</span><span style="background:var(--wb);color:var(--wt)">Hanya lihat</span><span style="opacity:.5">Tidak ada</span></div>
        <div class="mg" id="mg"></div></div>
</div></section>
@break

@case('keamanan')
<section class="s alt" id="keamanan"><div class="w rv">
    <h2>{{ $i['judul'] }}</h2>@if ($i['sub'])<p class="sub">{{ $i['sub'] }}</p>@endif
    <div class="grid">@foreach ($i['kartu'] ?? [] as $r)<div class="card sec"><div class="ic">&#10003;</div><h3>{{ $r['judul'] }}</h3><p>{{ $r['teks'] }}</p></div>@endforeach</div>
</div></section>
@break

@case('harga')
@if (count($plans))
<section class="s" id="harga"><div class="w rv">
    <h2>{{ $i['judul'] }}</h2>@if ($i['sub'])<p class="sub">{{ $i['sub'] }}</p>@endif
    <div class="grid">
    @foreach ($plans as $p)
        <div class="card price @if ($p->is_default) hl @endif">
            @if ($p->is_default)<span class="bd">Paket awal</span>@endif
            <h3>{{ $p->nama }}</h3>
            @if ($p->deskripsi)<p style="margin:0;color:var(--mut)">{{ $p->deskripsi }}</p>@endif
            <div class="rp">@if ((float) $p->harga_bulanan > 0){{ $rp($p->harga_bulanan) }}<small> / bulan</small>@else Gratis @endif</div>
            <ul>
                @if ((int) $p->trial_days > 0)<li>Coba {{ (int) $p->trial_days }} hari</li>@endif
                <li>{{ $p->max_users ? number_format($p->max_users, 0, ',', '.') . ' pengguna' : 'Pengguna tanpa batas' }}</li>
                <li>{{ $p->max_companies ? number_format($p->max_companies, 0, ',', '.') . ' perusahaan' : 'Perusahaan tanpa batas' }}</li>
                <li>{{ $p->max_tx_month ? number_format($p->max_tx_month, 0, ',', '.') . ' transaksi / bulan' : 'Transaksi tanpa batas' }}</li>
            </ul>
            <a class="btn {{ $p->is_default ? 'btn-brand' : '' }}" href="{{ $daftarUrl }}">{{ $open ? 'Mulai dengan ' . $p->nama : 'Masuk' }}</a>
        </div>
    @endforeach
    </div>
    @if (! empty($i['catatan']))<p class="note" style="text-align:center;margin-top:18px">{{ $i['catatan'] }}</p>@endif
</div></section>
@endif
@break

@case('testimoni')
@if (! empty($i['daftar']))
<section class="s alt" id="testimoni"><div class="w rv">
    <h2>{{ $i['judul'] }}</h2>@if ($i['sub'])<p class="sub">{{ $i['sub'] }}</p>@endif
    <div class="grid">@foreach ($i['daftar'] as $r)<div class="card quote"><p>&ldquo;{{ $r['teks'] }}&rdquo;</p><b>{{ $r['nama'] }}</b><small>{{ $r['jabatan'] }}</small></div>@endforeach</div>
</div></section>
@endif
@break

@case('faq')
@if (! empty($i['daftar']))
<section class="s" id="faq" style="padding-top:{{ $on('harga') ? '8px' : '68px' }}"><div class="w rv" style="max-width:46rem">
    <h2>{{ $i['judul'] }}</h2><p class="sub"></p>
    @foreach ($i['daftar'] as $r)<details><summary>{{ $r['tanya'] }}</summary><p>{{ $r['jawab'] }}</p></details>@endforeach
</div></section>
@endif
@break

@endswitch
@endforeach

@if ($c['cta']['aktif'] && $tampil($c['cta']['isi']['tombol_link']))
@php $t = $c['cta']['isi']; @endphp
<section class="s" style="padding-top:8px"><div class="w rv"><div class="band">
    <h2>{{ $t['judul'] }}</h2>@if ($t['sub'])<p>{{ $t['sub'] }}</p>@endif
    @if ($t['tombol_teks'])<a class="btn" href="{{ $L($t['tombol_link']) }}">{{ $t['tombol_teks'] }}</a>@endif
</div></div></section>
@endif

<footer><div class="w">
    <span>&copy; {{ date('Y') }} {{ $brand['nama'] }}@if ($u['footer_teks']) &middot; {{ $u['footer_teks'] }}@endif</span>
    <span class="ln">
        @if ($u['email_kontak'])<a href="mailto:{{ $u['email_kontak'] }}">{{ $u['email_kontak'] }}</a>@endif
        @if ($wa !== '')<a href="https://wa.me/{{ $wa }}" rel="noopener">WhatsApp</a>@endif
        <a href="{{ route('web.login') }}">Masuk</a>@if ($open)<a href="{{ route('web.register') }}">Daftar</a>@endif
    </span>
</div></footer>

<script>
(function () {
    var $ = function (s) { return document.querySelector(s); };
    $('#tm').onclick = function () { var r = document.documentElement, g = r.dataset.theme === 'dark' || (!r.dataset.theme && matchMedia('(prefers-color-scheme:dark)').matches); r.dataset.theme = g ? 'light' : 'dark'; try { localStorage.setItem('kasira-tema', r.dataset.theme); } catch (e) {} };

    var tb = $('#tabs'), pn = $('#pn');
    if (tb && pn) {
        var MOD = @json(array_values($c['fitur']['isi']['modul'] ?? []));
        var tab = function (m, b) {
            tb.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); });
            pn.innerHTML = '<h3></h3><p></p><div class="chips"></div>';
            pn.querySelector('h3').textContent = m.nama; pn.querySelector('p').textContent = m.deskripsi || '';
            (m.chip || []).forEach(function (t) { var s = document.createElement('span'); s.textContent = t; pn.querySelector('.chips').appendChild(s); });
        };
        MOD.forEach(function (m, i) { var b = document.createElement('button'); b.textContent = m.nama; b.onclick = function () { tab(m, b); }; tb.appendChild(b); if (!i) tab(m, b); });
    }

    var rl = $('#rl');
    if (rl) {
        var M = ['Pengaturan', 'Perusahaan', 'Buku Besar', 'Kas & Bank', 'Penjualan', 'Pembelian', 'Persediaan', 'Aset Tetap', 'Pajak', 'Laporan'];
        var R = {
            Owner: ['Pemilik perusahaan: akses penuh ke semua modul.', 'ffffffffff'],
            Admin: ['Mengelola pengguna dan pengaturan; transaksi niaga penuh, keuangan inti hanya lihat.', 'ffvvfffsvv'],
            Akuntan: ['Pemegang pembukuan: jurnal, kas & bank, aset, pajak, dan tutup periode.', 'vsffffffff'],
            Kasir: ['Transaksi kas dan penjualan harian.', 'nvnssvvnnv'],
            Gudang: ['Persediaan, penerimaan barang, dan pengiriman pesanan.', 'nvnnssfnnv'],
            Purchasing: ['Pembelian dan permintaan barang.', 'nvnnnssnnv']
        };
        var L = { f: 'Penuh', s: 'Sebagian', v: 'Hanya lihat', n: 'Tidak ada' };
        var role = function (k, b) {
            rl.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); });
            $('#rn').textContent = k; $('#rd').textContent = R[k][0]; $('#mg').innerHTML = '';
            M.forEach(function (m, i) { var c = R[k][1][i], d = document.createElement('div'); d.className = c; var n = document.createElement('b'); n.textContent = m; var s = document.createElement('small'); s.textContent = L[c]; d.append(n, s); $('#mg').appendChild(d); });
        };
        Object.keys(R).forEach(function (k, i) { var b = document.createElement('button'); b.textContent = k; b.onclick = function () { role(k, b); }; rl.appendChild(b); if (i === 2) role(k, b); });
    }

    var bars = $('#bars'), H = [38, 55, 44, 70, 62, 85, 74];
    if (bars) { H.forEach(function () { bars.appendChild(document.createElement('i')); }); setTimeout(function () { bars.querySelectorAll('i').forEach(function (b, i) { b.style.height = H[i] + '%'; }); }, 250); }
    var count = function (el) {
        var t = +el.dataset.n, st = performance.now();
        (function f(n) { var p = Math.min((n - st) / 1100, 1); el.textContent = Math.round(t * p) + (p === 1 ? (el.dataset.p || '') : ''); if (p < 1) requestAnimationFrame(f); })(st);
    };
    var io = new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); e.target.querySelectorAll('[data-n]').forEach(count); if (e.target.dataset.n) count(e.target); io.unobserve(e.target); } }); }, { threshold: .15 });
    document.querySelectorAll('.rv,.strip,.mock').forEach(function (e) { io.observe(e); });
})();
</script>
</body>
</html>
