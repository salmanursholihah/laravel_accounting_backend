{{-- Rail ikon + panel fitur (meniru prototipe terpadu). Data dari App\Support\Web\Navigation::modules(). --}}
@php
    $modul = app(\App\Support\Web\Navigation::class)->modules(auth()->user());
    $aktif = null;
    foreach ($modul as $m) {
        foreach ($m['grup'] as $g) {
            foreach ($g['item'] as $it) {
                if (request()->routeIs($it['match'])) { $aktif = $m['no']; break 3; }
            }
        }
    }
    $ikon = [
        'Beranda' => 'M3 3h7v9H3zM14 3h7v5h-7zM14 12h7v9h-7zM3 16h7v5H3z',
        'Pengaturan' => 'M4 7h9M17 7h3M4 17h3M11 17h9M15 7m-2 0a2 2 0 104 0 2 2 0 10-4 0M9 17m-2 0a2 2 0 104 0 2 2 0 10-4 0',
        'Perusahaan' => 'M4 21V5l8-2v18M12 9h8v12M8 8h1M8 12h1M8 16h1',
        'Buku Besar' => 'M6 3h12v18H6zM6 7H4M6 12H4M6 17H4M10 8h4',
        'Kas & Bank' => 'M3 10l9-6 9 6M5 10v8M9 10v8M15 10v8M19 10v8M3 21h18',
        'Penjualan' => 'M3 17l6-6 4 4 8-8M15 7h6v6',
        'Pembelian' => 'M3 4h2l2 12h11l2-8H7',
        'Persediaan' => 'M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4M12 11v10',
        'Aset Tetap' => 'M3 21h18M5 21V9l7-5 7 5v12M10 21v-6h4v6',
        'Pajak' => 'M6 3h12v18l-3-2-3 2-3-2-3 2zM9 8h6M9 12h6',
        'Laporan' => 'M12 3v9h9A9 9 0 0012 3zM10 5a8 8 0 108 8',
    ];
    $kelas = ['t' => 'ty', 'm' => 'mm', 'l' => 'll', 'k' => 'kk'];
@endphp
<nav class="rail" id="rail" aria-label="Modul">
    @php $brand ??= \App\Services\Platform\Branding\PlatformBranding::get(); @endphp
    <div class="logo">@if ($brand['ada_logo'])<img src="{{ $brand['logo_url'] }}" alt="" style="width:100%;height:100%;object-fit:contain;border-radius:12px">@else{{ mb_strtoupper(mb_substr($brand['nama'], 0, 1)) }}@endif</div>
    <a class="rb @if (request()->routeIs('web.dashboard')) on @endif" href="{{ route('web.dashboard') }}">
        <svg viewBox="0 0 24 24"><path d="{{ $ikon['Beranda'] }}"/></svg>Beranda
    </a>
    @foreach ($modul as $m)
        <button type="button" class="rb @if ($aktif === $m['no']) on @endif" data-pane="p{{ $m['no'] }}">
            <svg viewBox="0 0 24 24"><path d="{{ $ikon[$m['nama']] ?? $ikon['Pengaturan'] }}"/></svg>{{ $m['nama'] }}
        </button>
    @endforeach
</nav>
<div class="scrim" id="scrim"></div>
<aside class="fly" id="fly" aria-label="Fitur">
    @foreach ($modul as $m)
        <div class="fpane" id="p{{ $m['no'] }}">
            <h2>{{ $m['nama'] }}</h2><div class="bar"></div>
            @foreach ($m['grup'] as $g)
                <div class="grp">
                    <h3>{{ $g['judul'] }}</h3>
                    <div class="cards">
                        @foreach ($g['item'] as $it)
                            <a class="fc {{ $kelas[$g['jenis']] }} @if (request()->routeIs($it['match'])) cur @endif" href="{{ route($it['route']) }}">{{ $it['label'] }}@if (in_array($it['label'], \App\Support\Web\Navigation::SEGERA, true) && ! in_array($it['label'], config('kasira.segera_aktif', []), true)) <small style="margin-left:.35rem;padding:0 .35rem;border-radius:999px;border:1px solid currentColor;font-size:.65em;opacity:.8">Segera</small>@endif</a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach
</aside>
