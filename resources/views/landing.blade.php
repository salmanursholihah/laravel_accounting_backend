{{-- Landing page publik "/". Hanya memakai angka nyata dari katalog RBAC; grafik pada hero adalah contoh tampilan. --}}
@php $brand = \App\Services\Platform\Branding\PlatformBranding::get(); @endphp
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $brand['nama'] }} - Aplikasi akuntansi untuk seluruh tim</title>
<meta name="description" content="Buku besar, kas & bank, penjualan, pembelian, persediaan, aset, dan pajak dalam satu aplikasi dengan hak akses per peran.">
@include('layouts.partials.styles')
@include('layouts.partials.branding')
<style>
html{scroll-behavior:smooth;height:auto}body{height:auto}
.w{max-width:70rem;margin:0 auto;padding:0 22px}
nav.lp{position:sticky;top:0;z-index:50;background:color-mix(in srgb,var(--sf) 88%,transparent);backdrop-filter:blur(10px);border-bottom:1px solid var(--ln)}
nav.lp .w{display:flex;align-items:center;gap:22px;height:62px}nav.lp .brand{font-size:19px;margin-right:auto}
nav.lp a.l{color:var(--mut);font-weight:600}nav.lp a.l:hover{color:var(--ink)}
.hero{padding:64px 0 48px;background:radial-gradient(900px 400px at 85% -10%,color-mix(in srgb,var(--pri) 22%,transparent),transparent)}
.hero .w{display:grid;grid-template-columns:1.05fr 1fr;gap:44px;align-items:center}
.pill{display:inline-block;background:var(--okb);color:var(--ok);border-radius:20px;padding:3px 12px;font-weight:700;font-size:12.5px;margin-bottom:14px}
.hero h1{font-size:46px;line-height:1.1;letter-spacing:-.02em;margin-bottom:14px}.hero h1 em{font-style:normal;color:var(--pri)}
.hero p.lead{font-size:17px;color:var(--mut);max-width:32rem;margin:0 0 24px}
.cta{display:flex;gap:10px;flex-wrap:wrap}.cta .btn{padding:11px 20px;font-size:15px;border-radius:12px}
.mock{background:var(--sf);border:1px solid var(--ln);border-radius:18px;padding:18px;box-shadow:0 24px 60px rgba(0,0,0,.14);transform:perspective(1200px) rotateY(-5deg) rotateX(2deg);transition:.4s}.mock:hover{transform:none}
.mock .tag{font-size:11px;color:var(--mut);text-align:right}
.mk{display:grid;grid-template-columns:1fr 1fr;gap:10px;margin:8px 0 14px}.mk div{background:var(--bg);border-radius:12px;padding:10px 12px}
.mk small{color:var(--mut);font-weight:600}.mk b{display:block;font-size:20px}
.bars{display:flex;align-items:flex-end;gap:7px;height:110px}.bars i{flex:1;border-radius:6px 6px 0 0;background:var(--pri);height:0;transition:height 1s cubic-bezier(.2,.8,.2,1)}.bars i:nth-child(even){background:var(--ac)}
.strip{border-block:1px solid var(--ln);background:var(--sf)}.strip .w{display:grid;grid-template-columns:repeat(4,1fr);text-align:center;padding-block:22px}
.strip b{display:block;font-size:30px;color:var(--pri)}.strip span{color:var(--mut);font-weight:600}
section.s{padding:64px 0}section.s h2{font-size:30px;margin-bottom:6px}section.s .sub{color:var(--mut);margin:0 0 26px;max-width:36rem}
.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:16px}
.tabs button,.rl button{border:1px solid var(--ln);background:var(--sf);border-radius:10px;padding:7px 14px;font-weight:700;color:var(--mut)}
.tabs button.on,.rl button.on{background:var(--pri);border-color:var(--pri);color:#fff}
.pn{background:var(--sf);border:1px solid var(--ln);border-radius:16px;padding:22px;min-height:150px}
.pn h3{font-size:18px}.pn p{color:var(--mut);margin:0 0 12px}.chips{display:flex;flex-wrap:wrap;gap:8px}
.chips span{background:var(--bg);border:1px solid var(--ln);border-radius:20px;padding:4px 12px;font-weight:600;font-size:13px}
.rl{display:flex;gap:6px;flex-wrap:wrap;margin-bottom:16px}
.mg{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px;margin-top:14px}
.mg div{border-radius:12px;padding:10px 12px;border:1px solid var(--ln);background:var(--bg);transition:.25s}.mg small{display:block;font-weight:700;font-size:11.5px}
.mg .f{background:var(--okb);border-color:var(--ok);color:var(--ok)}.mg .s{background:var(--bl);border-color:var(--blt);color:var(--blt)}.mg .v{background:var(--wb);border-color:var(--wt);color:var(--wt)}.mg .n{opacity:.45}
.three{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:14px}
.three .card h3{font-size:16px}.three .card p{margin:0;color:var(--mut)}
.sa{background:var(--rail);color:#fff;border-radius:18px;padding:28px;display:flex;gap:20px;justify-content:space-between;align-items:center;flex-wrap:wrap}
.sa h3{color:#fff;font-size:20px}.sa p{margin:0;color:#BFD6CF;max-width:34rem}
details{background:var(--sf);border:1px solid var(--ln);border-radius:12px;padding:12px 16px;margin-bottom:8px}summary{font-weight:700;cursor:pointer}details p{color:var(--mut);margin:8px 0 0}
footer{border-top:1px solid var(--ln);padding:26px 0;color:var(--mut)}footer .w{display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}
.rv{opacity:0;transform:translateY(18px);transition:.6s}.rv.in{opacity:1;transform:none}
@media(max-width:860px){.hero .w{grid-template-columns:1fr}.hero h1{font-size:34px}.strip .w{grid-template-columns:1fr 1fr;gap:14px}nav.lp a.l{display:none}.mock{transform:none}}
@media(prefers-reduced-motion:reduce){.rv{opacity:1;transform:none}.bars i{transition:none}}
</style>
</head>
<body>
<nav class="lp"><div class="w">
    <div class="brand">@include('layouts.partials.brand-mark')</div>
    <a class="l" href="#fitur">Fitur</a><a class="l" href="#peran">Peran</a><a class="l" href="#aman">Keamanan</a><a class="l" href="#faq">FAQ</a>
    <button type="button" class="ib" id="tm" aria-label="Ganti tema">&#9680;</button>
    <a class="btn btn-brand" href="{{ route('web.login') }}">Masuk</a>
</div></nav>

<header class="hero"><div class="w">
    <div>
        <span class="pill">Multi-perusahaan &middot; Hak akses per peran</span>
        <h1>Pembukuan yang <em>rapi</em>, tim yang sejalan.</h1>
        <p class="lead">Dari kasir sampai akuntan, setiap orang melihat menu yang memang tugasnya. Jurnal, kas & bank, stok, aset, hingga pajak dalam satu tempat.</p>
        <div class="cta"><a class="btn btn-brand" href="{{ route('web.login') }}">Masuk ke aplikasi</a><a class="btn" href="#peran">Lihat hak akses peran</a></div>
    </div>
    <div class="mock" aria-hidden="true">
        <div class="tag">Contoh tampilan</div>
        <div class="mk"><div><small>Kas & Bank</small><b data-n="248">0</b></div><div><small>Faktur terbit</small><b data-n="36">0</b></div></div>
        <div class="bars" id="bars"></div>
    </div>
</div></header>

<div class="strip"><div class="w">
    <div><b data-n="88" data-p="+">0</b><span>fitur terkelola</span></div>
    <div><b data-n="11">0</b><span>modul</span></div>
    <div><b data-n="6">0</b><span>peran bawaan</span></div>
    <div><b data-n="2" data-s="FA">0</b><span>verifikasi 2 langkah</span></div>
</div></div>

<section class="s" id="fitur"><div class="w rv">
    <h2>Semua alur keuangan, satu aplikasi</h2><p class="sub">Pilih modul untuk melihat isinya.</p>
    <div class="tabs" id="tabs"></div><div class="pn" id="pn"></div>
</div></section>

<section class="s" id="peran" style="background:var(--sf);border-block:1px solid var(--ln)"><div class="w rv">
    <h2>Masuk sebagai siapa pun, menu menyesuaikan</h2><p class="sub">Klik sebuah peran untuk melihat modul yang bisa diakses.</p>
    <div class="rl" id="rl"></div><div class="pn"><h3 id="rn"></h3><p id="rd"></p>
        <div class="chips" style="margin-bottom:0"><span style="background:var(--okb);color:var(--ok)">Penuh</span><span style="background:var(--bl);color:var(--blt)">Sebagian</span><span style="background:var(--wb);color:var(--wt)">Hanya lihat</span><span style="opacity:.5">Tidak ada</span></div>
        <div class="mg" id="mg"></div></div>
</div></section>

<section class="s" id="aman"><div class="w rv">
    <h2>Aman sejak dari pintu masuk</h2><p class="sub">Data tiap perusahaan terpisah, setiap aksi tercatat.</p>
    <div class="three">
        <div class="card"><h3>Verifikasi dua langkah</h3><p>Kode TOTP dan kode pemulihan. Wajib untuk Super Admin.</p></div>
        <div class="card"><h3>Persetujuan & log aktivitas</h3><p>Aturan persetujuan bertingkat dan jejak audit setiap perubahan.</p></div>
        <div class="card"><h3>Periode terkunci</h3><p>Tutup periode agar angka yang sudah final tidak berubah.</p></div>
    </div>
</div></section>

<section class="s" id="faq" style="padding-top:0"><div class="w rv" style="max-width:46rem">
    <h2>Pertanyaan umum</h2><p class="sub"></p>
    <details><summary>Peran apa saja yang bisa masuk?</summary><p>Pengguna perusahaan (Owner, Admin, Akuntan, Kasir, Gudang, Purchasing) masuk lewat tombol Masuk di halaman ini.</p></details>
    <details><summary>Bisa satu orang di banyak perusahaan?</summary><p>Bisa. Setelah masuk, pilih perusahaan aktif, dan peran bisa berbeda di tiap perusahaan.</p></details>
    <details><summary>Saya lupa kata sandi.</summary><p>Gunakan tautan "Lupa kata sandi" di halaman masuk.</p></details>
</div></section>

<footer><div class="w"><span>&copy; {{ date('Y') }} {{ $brand['nama'] }}</span><span><a href="{{ route('web.login') }}">Masuk</a></span></div></footer>

<script>
(function () {
    var $ = function (s) { return document.querySelector(s); };
    $('#tm').onclick = function () { var r = document.documentElement, g = r.dataset.theme === 'dark' || (!r.dataset.theme && matchMedia('(prefers-color-scheme:dark)').matches); r.dataset.theme = g ? 'light' : 'dark'; try { localStorage.setItem('kasira-tema', r.dataset.theme); } catch (e) {} };
    var MOD = {
        'Buku Besar': ['Jurnal, akun perkiraan, anggaran, dan pengajuan RAB.', ['Akun perkiraan', 'Jurnal umum', 'Histori akun', 'Monitor anggaran', 'Transfer anggaran']],
        'Kas & Bank': ['Penerimaan, pembayaran, transfer, dan rekonsiliasi bank.', ['Penerimaan', 'Pembayaran', 'Transfer bank', 'Rekening koran', 'Rekonsiliasi']],
        'Penjualan': ['Dari penawaran sampai penerimaan pembayaran.', ['Faktur penjualan', 'Pesanan', 'Pengiriman', 'Retur', 'Komisi & target']],
        'Pembelian': ['Pesanan, penerimaan barang, faktur, dan pembayaran pemasok.', ['Pesanan pembelian', 'Penerimaan barang', 'Faktur pembelian', 'Harga pemasok']],
        'Persediaan': ['Stok per gudang, pemindahan, dan stok opname.', ['Barang & jasa', 'Gudang', 'Penyesuaian', 'Stok opname', 'Stok minimum']],
        'Aset & Pajak': ['Penyusutan, disposisi aset, kode pajak, dan faktur pajak.', ['Aset tetap', 'Disposisi', 'Kode pajak', 'Email faktur pajak']],
        'Laporan': ['Laporan keuangan, umur piutang/utang, dan SPT PPN.', ['Laporan keuangan', 'Umur piutang', 'Umur utang', 'SPT PPN']]
    };
    var tb = $('#tabs'), pn = $('#pn');
    function tab(k, b) {
        tb.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); });
        pn.innerHTML = '<h3></h3><p></p><div class="chips"></div>';
        pn.querySelector('h3').textContent = k; pn.querySelector('p').textContent = MOD[k][0];
        MOD[k][1].forEach(function (t) { var s = document.createElement('span'); s.textContent = t; pn.querySelector('.chips').appendChild(s); });
    }
    Object.keys(MOD).forEach(function (k, i) { var b = document.createElement('button'); b.textContent = k; b.onclick = function () { tab(k, b); }; tb.appendChild(b); if (!i) tab(k, b); });

    var M = ['Pengaturan', 'Perusahaan', 'Buku Besar', 'Kas & Bank', 'Penjualan', 'Pembelian', 'Persediaan', 'Aset Tetap', 'Pajak', 'Laporan'];
    var R = {
        Owner: ['Pemilik perusahaan: akses penuh ke semua modul.', 'ffffffffff'],
        Admin: ['Mengelola pengguna dan pengaturan; transaksi niaga penuh, keuangan inti hanya lihat.', 'ffvvfffsvv'],
        Akuntan: ['Pemegang pembukuan: jurnal, kas & bank, aset, pajak, dan tutup periode.', 'vsffffffff'],
        Kasir: ['Transaksi kas dan penjualan harian.', 'nvnssvvnnv'],
        Gudang: ['Persediaan, penerimaan barang, dan pengiriman pesanan.', 'nvnnssfnnv'],
        Purchasing: ['Pembelian dan permintaan barang.', 'nvnnnssnnv']
    };
    var L = { f: 'Penuh', s: 'Sebagian', v: 'Hanya lihat', n: 'Tidak ada' }, rl = $('#rl');
    function role(k, b) {
        rl.querySelectorAll('button').forEach(function (x) { x.classList.toggle('on', x === b); });
        $('#rn').textContent = k; $('#rd').textContent = R[k][0]; $('#mg').innerHTML = '';
        M.forEach(function (m, i) { var c = R[k][1][i], d = document.createElement('div'); d.className = c; var n = document.createElement('b'); n.textContent = m; var s = document.createElement('small'); s.textContent = L[c]; d.append(n, s); $('#mg').appendChild(d); });
    }
    Object.keys(R).forEach(function (k, i) { var b = document.createElement('button'); b.textContent = k; b.onclick = function () { role(k, b); }; rl.appendChild(b); if (i === 2) role(k, b); });

    var bars = $('#bars'), H = [38, 55, 44, 70, 62, 85, 74];
    H.forEach(function () { bars.appendChild(document.createElement('i')); });
    function go() { bars.querySelectorAll('i').forEach(function (b, i) { b.style.height = H[i] + '%'; }); }
    function count(el) {
        var t = +el.dataset.n, st = performance.now();
        (function f(n) { var p = Math.min((n - st) / 1100, 1); el.textContent = Math.round(t * p) + (p === 1 ? (el.dataset.p || '') + (el.dataset.s || '') : ''); if (p < 1) requestAnimationFrame(f); })(st);
    }
    var io = new IntersectionObserver(function (es) { es.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('in'); e.target.querySelectorAll('[data-n]').forEach(count); io.unobserve(e.target); } }); }, { threshold: .15 });
    document.querySelectorAll('.rv,.strip,.mock').forEach(function (e) { io.observe(e); });
    setTimeout(go, 250);
})();
</script>
</body>
</html>
