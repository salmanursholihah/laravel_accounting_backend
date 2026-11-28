@extends('layouts.app')
@section('title', 'Beranda')

@push('styles')
<style>
    #dash .roles{display:flex;gap:4px;background:var(--sf);border:1px solid var(--ln);border-radius:10px;padding:3px;flex-wrap:wrap}
    #dash .roles a{border-radius:8px;padding:5px 12px;font-weight:600;color:var(--mut)}
    #dash .roles a[aria-current="true"]{background:var(--pri);color:#fff}
    #dash .hd{display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px}
    #dash .crumb{color:var(--mut);font-size:12.5px;margin-top:2px}
    #dash .kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:14px;margin-bottom:14px}
    #dash .card{margin:0}
    #dash .kpi{border-left:4px solid var(--c)}
    #dash .kpi small{color:var(--mut);font-weight:600}
    #dash .kpi div{font-size:22px;font-weight:800;margin-top:2px}
    #dash .kpi span{font-size:12px;font-weight:600;color:var(--mut)}
    #dash .grid{display:grid;grid-template-columns:repeat(12,1fr);gap:14px}
    #dash .c7{grid-column:span 7}#dash .c5{grid-column:span 5}#dash .c4{grid-column:span 4}#dash .c8{grid-column:span 8}#dash .c12{grid-column:span 12}
    #dash .card h3{margin:0 0 12px;font-size:14px;font-weight:700}
    #dash .leg{display:flex;gap:14px;font-size:12px;color:var(--mut);margin-bottom:6px}
    #dash .leg i{display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:5px}
    #dash .att{list-style:none;margin:0;padding:0;display:grid;gap:8px}
    #dash .att li{display:flex;gap:10px;align-items:center;padding:9px 10px;border-radius:10px;background:var(--bg)}
    #dash .att li::before{content:"";width:8px;height:8px;border-radius:50%;background:var(--c);flex:none}
    #dash .att b{margin-left:auto;color:var(--mut);font-weight:600;font-size:12px}
    #dash .att a{color:var(--ink)}
    #dash .stack{display:flex;height:16px;border-radius:8px;overflow:hidden;margin:6px 0 12px;background:var(--bg)}
    #dash .rows{display:grid;gap:7px}
    #dash .rows div{display:flex;justify-content:space-between;gap:8px}
    #dash .rows i{display:inline-block;width:10px;height:10px;border-radius:3px;margin-right:8px}
    #dash .top{display:grid;gap:10px;margin:0;padding:0;list-style:none}
    #dash .top li{display:grid;grid-template-columns:20px 1fr auto;gap:8px;align-items:center}
    #dash .top .bar2{grid-column:2/4;height:6px;border-radius:4px;background:var(--bg);overflow:hidden}
    #dash .top .bar2 i{display:block;height:100%;background:var(--pri)}
    #dash .none{color:var(--mut);margin:0}
    :root{--warn:#B77905}
    @media(prefers-color-scheme:dark){:root:not([data-theme="light"]){--warn:#E9B948}}
    :root[data-theme="dark"]{--warn:#E9B948}
    @media(max-width:1000px){#dash .c7,#dash .c5,#dash .c4,#dash .c8{grid-column:span 12}}
</style>
@endpush

@section('content')
@php
    use App\Services\Home\DashboardService as DS;
    $rutePanel = collect($shortcuts)->pluck('route')->all();
    $fmtQty = fn ($v) => number_format($v, fmod($v, 1) == 0 ? 0 : 2, ',', '.');
@endphp
<div id="dash">
@if ($data)
    <div class="hd">
        <div>
            <h1>Ringkasan {{ $data['bulan'] }}</h1>
            <div class="crumb">{{ $data['sub'] }} &middot; {{ $activeCompany->nama }}</div>
        </div>
        @if (count($tabs) > 1)
            <nav class="roles" aria-label="Tampilan per role">
                @foreach ($tabs as $t)
                    <a href="{{ route('web.dashboard', ['role' => $t]) }}" @if ($t === $data['role']) aria-current="true" @endif>{{ $t }}</a>
                @endforeach
            </nav>
        @endif
    </div>

    <div class="kpis">
        @foreach ($data['kpi'] as $k)
            <div class="card kpi" style="--c:{{ $k[3] }}">
                <small>{{ $k[0] }}</small>
                <div>{{ $k[1] }}</div>
                <span>{{ $k[2] }}</span>
            </div>
        @endforeach
    </div>

    <div class="grid">
        @if ($data['grafik'])
            @php
                $g = $data['grafik'];
                $maks = max(1, max($g['jual']), max($g['beli']));
                $skala = 125 / $maks;
            @endphp
            <section class="card c7">
                <h3>Penjualan dan pembelian, 12 bulan terakhir</h3>
                <div class="leg">
                    @if ($g['tampil_jual'])<span><i style="background:var(--pri)"></i>Penjualan</span>@endif
                    @if ($g['tampil_beli'])<span><i style="background:var(--ac)"></i>Pembelian</span>@endif
                </div>
                <svg viewBox="0 0 560 190" width="100%" role="img" aria-label="Grafik batang penjualan dan pembelian 12 bulan terakhir (DPP faktur terposting)">
                    @foreach ([0, 1, 2, 3] as $i)
                        <line x1="30" x2="560" y1="{{ 20 + $i * 45 }}" y2="{{ 20 + $i * 45 }}" stroke="var(--ln)"/>
                    @endforeach
                    @foreach ($g['bulan'] as $i => $nama)
                        @php
                            $x = 36 + $i * 44;
                            $hj = $g['jual'][$i] * $skala;
                            $hb = $g['beli'][$i] * $skala;
                        @endphp
                        @if ($g['tampil_jual'])
                            <rect x="{{ $x }}" y="{{ round(155 - $hj, 1) }}" width="16" height="{{ round($hj, 1) }}" rx="3" fill="var(--pri)"><title>Penjualan {{ $nama }}: {{ DS::rp($g['jual'][$i]) }}</title></rect>
                        @endif
                        @if ($g['tampil_beli'])
                            <rect x="{{ $x + 18 }}" y="{{ round(155 - $hb, 1) }}" width="16" height="{{ round($hb, 1) }}" rx="3" fill="var(--ac)"><title>Pembelian {{ $nama }}: {{ DS::rp($g['beli'][$i]) }}</title></rect>
                        @endif
                        <text x="{{ $x + 17 }}" y="176" font-size="10.5" text-anchor="middle" fill="var(--mut)">{{ $nama }}</text>
                    @endforeach
                </svg>
            </section>
        @endif

        <section class="card {{ $data['grafik'] ? 'c5' : 'c12' }}">
            <h3>Perlu perhatian</h3>
            @if (count($data['perhatian']))
                <ul class="att">
                    @foreach ($data['perhatian'] as $i => $p)
                        <li style="--c:{{ $i % 2 ? 'var(--warn)' : 'var(--bad)' }}">
                            @if ($p[2] && in_array($p[2], $rutePanel, true))
                                <a href="{{ route($p[2]) }}">{{ $p[0] }}</a>
                            @else
                                {{ $p[0] }}
                            @endif
                            <b>{{ $p[1] }}</b>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="none">Tidak ada yang perlu ditindaklanjuti saat ini.</p>
            @endif
        </section>

        @if ($data['umur'] !== null)
            @php $totalUmur = array_sum(array_column($data['umur'], 1)); @endphp
            <section class="card c4">
                <h3>Umur piutang</h3>
                @if ($totalUmur > 0)
                    <div class="stack">
                        @foreach ($data['umur'] as $u)
                            @if ($u[1] > 0)<div style="flex:{{ $u[1] }};background:{{ $u[2] }}" title="{{ $u[0] }}"></div>@endif
                        @endforeach
                    </div>
                    <div class="rows">
                        @foreach ($data['umur'] as $u)
                            <div><span><i style="background:{{ $u[2] }}"></i>{{ $u[0] }}</span><b>{{ DS::rp($u[1]) }}</b></div>
                        @endforeach
                    </div>
                @else
                    <p class="none">Tidak ada piutang berjalan.</p>
                @endif
            </section>
        @endif

        @if ($data['terlaris'] !== null)
            @php $maksQty = max(1, collect($data['terlaris'])->max(fn ($t) => $t[1]) ?? 1); @endphp
            <section class="card c8">
                <h3>Barang terlaris bulan ini</h3>
                @if (count($data['terlaris']))
                    <ul class="top">
                        @foreach ($data['terlaris'] as $i => $t)
                            <li>
                                <b>{{ $i + 1 }}</b><span>{{ $t[0] }}</span><span>{{ $fmtQty($t[1]) }} terjual</span>
                                <div class="bar2"><i style="width:{{ round($t[1] / $maksQty * 100, 1) }}%"></i></div>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="none">Belum ada penjualan barang yang diposting bulan ini.</p>
                @endif
            </section>
        @endif
    </div>
@else
    <div class="card">
        <h2 style="margin:0 0 .25rem;font-size:19px">Halo, {{ auth()->user()->name }}</h2>
        <p class="hint" style="margin:0">Perusahaan aktif: <b>{{ $activeCompany->nama }}</b>@if ($activeRole) ({{ $activeRole }})@endif</p>
    </div>
    <div class="card">
        <h3>Pintasan</h3>
        @forelse ($shortcuts as $s)
            <p style="margin:.3rem 0"><a href="{{ route($s['route']) }}">{{ $s['label'] }}</a></p>
        @empty
            <p class="hint">Belum ada fitur panel yang bisa Anda akses.</p>
        @endforelse
    </div>
@endif
</div>
@endsection
