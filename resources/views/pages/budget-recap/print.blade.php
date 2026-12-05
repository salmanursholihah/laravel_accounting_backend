{{-- PDF Rekap RAB (DomPDF). Khusus PDF: warna tetap, tanpa flex/grid/variabel CSS. Data dari BudgetRecapService::build(). --}}
@php
    $rp = fn ($v) => number_format((float) $v, 0, ',', '.');
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Rekap RAB {{ $r['tahun'] }}</title>
<style>
    @page { margin: 36px 36px 46px 36px; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 7.5pt; color: #14211E; }
    .co { font-size: 13pt; font-weight: bold; }
    .ttl { font-size: 12pt; font-weight: bold; margin-top: 6px; }
    .sub { color: #444; margin-top: 2px; }
    h4 { margin: 14px 0 0 0; font-size: 9pt; }
    table { width: 100%; border-collapse: collapse; margin-top: 5px; }
    th { background: #E8ECEA; text-align: left; font-weight: bold; padding: 3px 4px; border-bottom: 1px solid #999; }
    td { padding: 3px 4px; border-bottom: 1px solid #E2E6E4; vertical-align: top; }
    tr { page-break-inside: avoid; }
    thead { display: table-header-group; }
    .r { text-align: right; white-space: nowrap; }
    tr.tot td { font-weight: bold; border-top: 1px solid #555; background: #F2F5F2; }
</style>
</head>
<body>
<div class="co">{{ $perusahaan }}</div>
<div class="ttl">Rekap RAB Tahunan {{ $r['tahun'] }}</div>
<div class="sub">Hanya RAB Tahunan final{{ $divisiLabel ? ' — Divisi ' . $divisiLabel : '' }}. {{ $r['n_final'] }} dari {{ $r['n_divisi'] }} divisi aktif sudah final. Angka dalam rupiah.</div>

<h4>Per divisi</h4>
<table>
    <thead><tr><th>Divisi</th><th>Nomor RAB</th><th class="r">Item</th><th class="r">Subtotal</th><th class="r">Cadangan</th><th class="r">Total</th></tr></thead>
    <tbody>
    @forelse ($r['divisi'] as $d)
        <tr><td>{{ $d['kode'] }} - {{ $d['nama'] }}</td><td>{{ $d['nomor'] ?? '-' }}</td><td class="r">{{ $d['item'] }}</td><td class="r">{{ $rp($d['subtotal']) }}</td><td class="r">{{ $rp($d['cadangan']) }}</td><td class="r">{{ $rp($d['grand']) }}</td></tr>
    @empty
        <tr><td colspan="6">Belum ada RAB Tahunan final.</td></tr>
    @endforelse
    @if (! empty($r['divisi']))
        <tr class="tot"><td colspan="3">TOTAL</td><td class="r">{{ $rp($r['total']['subtotal']) }}</td><td class="r">{{ $rp($r['total']['cadangan']) }}</td><td class="r">{{ $rp($r['total']['grand']) }}</td></tr>
    @endif
    </tbody>
</table>

@if (! empty($r['kategori']))
<h4>Per kategori (tanpa cadangan)</h4>
<table>
    <thead><tr><th>Kategori</th><th class="r">Item</th><th class="r">Subtotal</th></tr></thead>
    <tbody>
    @foreach ($r['kategori'] as $k)
        <tr><td>{{ $k['kategori'] }}</td><td class="r">{{ $k['item'] }}</td><td class="r">{{ $rp($k['subtotal']) }}</td></tr>
    @endforeach
    </tbody>
</table>

<h4>Per bulan rencana (nilai item, tanpa cadangan)</h4>
<table>
    <thead><tr><th>Divisi</th>@foreach ($bulan as $nm)<th class="r">{{ $nm }}</th>@endforeach<th class="r">Tanpa bln</th><th class="r">Total</th></tr></thead>
    <tbody>
    @foreach ($r['bulan'] as $b)
        <tr><td>{{ $b['kode'] }}</td>@for ($m = 1; $m <= 12; $m++)<td class="r">{{ bccomp($b['nilai'][$m], '0', 4) === 0 ? '-' : $rp($b['nilai'][$m]) }}</td>@endfor<td class="r">{{ bccomp($b['nilai'][0], '0', 4) === 0 ? '-' : $rp($b['nilai'][0]) }}</td><td class="r">{{ $rp($b['total']) }}</td></tr>
    @endforeach
        <tr class="tot"><td>TOTAL</td>@for ($m = 1; $m <= 12; $m++)<td class="r">{{ bccomp($r['total_bulan'][$m], '0', 4) === 0 ? '-' : $rp($r['total_bulan'][$m]) }}</td>@endfor<td class="r">{{ bccomp($r['total_bulan'][0], '0', 4) === 0 ? '-' : $rp($r['total_bulan'][0]) }}</td><td class="r">{{ $rp($r['total']['subtotal']) }}</td></tr>
    </tbody>
</table>
@endif

@if (! empty($r['belum']))
<h4>Divisi yang belum punya RAB Tahunan final</h4>
<table>
    <thead><tr><th>Divisi</th><th>Status</th><th>Nomor</th><th>Tenggat usulan</th></tr></thead>
    <tbody>
    @foreach ($r['belum'] as $b)
        <tr><td>{{ $b['kode'] }} - {{ $b['nama'] }}</td><td>{{ $b['label'] }}</td><td>{{ $b['nomor'] ?? '-' }}</td><td>{{ $b['tenggat'] }}</td></tr>
    @endforeach
    </tbody>
</table>
@endif
</body>
</html>
