{{-- PDF RAB (DomPDF). Khusus PDF: warna tetap, tanpa flex/grid/variabel CSS. Data dari BudgetRequestPrinter::data(). --}}
@php
    $rp = fn ($v) => \App\Support\Web\Fmt::rp($v);
    $warna = ['ok' => ['#E3F3E8', '#1E6B38'], 'warn' => ['#FFF1D6', '#8A5A00'], 'bad' => ['#FBE3E3', '#9B1C1C'], 'off' => ['#ECEFEE', '#444444']][$banner['tone']];
    $kecil = $pivot ? '7pt' : '8.5pt';
@endphp
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>RAB {{ $req->nomor ?? 'Draft' }}</title>
<style>
    @page { margin: 36px 36px 46px 36px; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: {{ $kecil }}; color: #14211E; }
    .co { font-size: 13pt; font-weight: bold; }
    .addr { color: #444; margin-top: 1px; }
    .ttl { font-size: 12pt; font-weight: bold; margin-top: 8px; }
    .hdr { color: #444; margin-top: 2px; }
    .banner { margin-top: 8px; padding: 5px 8px; font-weight: bold; background: {{ $warna[0] }}; color: {{ $warna[1] }}; border: 1px solid {{ $warna[1] }}; }
    table { width: 100%; border-collapse: collapse; margin-top: 8px; }
    th { background: #E8ECEA; text-align: left; font-weight: bold; padding: 3px 4px; border-bottom: 1px solid #999; }
    td { padding: 3px 4px; border-bottom: 1px solid #E2E6E4; vertical-align: top; }
    tr { page-break-inside: avoid; }
    thead { display: table-header-group; }
    .r { text-align: right; white-space: nowrap; }
    tr.tot td { font-weight: bold; border-top: 1px solid #555; background: #F2F5F2; }
    .meta td { border: 0; padding: 1px 4px; }
    h4 { margin: 12px 0 0 0; font-size: 9pt; }
    .sign td { border: 0; text-align: center; vertical-align: bottom; width: {{ count($tanda_tangan) > 0 ? floor(100 / count($tanda_tangan)) : 100 }}%; }
    .sign .space { height: 48px; }
    .sign .line { border-top: 1px solid #333; padding-top: 2px; font-weight: bold; }
    .small { color: #555; font-size: 7pt; }
</style>
</head>
<body>
<div class="co">{{ $perusahaan }}</div>
@if ($alamat)<div class="addr">{{ $alamat }}</div>@endif
<div class="ttl">RENCANA ANGGARAN BIAYA (RAB)</div>
@if ($header_teks)<div class="hdr">{{ $header_teks }}</div>@endif
<div class="banner">{{ $banner['teks'] }}</div>

<table class="meta">
    <tr><td style="width:16%">Nomor</td><td style="width:34%">: {{ $req->nomor ?? '(belum diajukan)' }}</td><td style="width:16%">Tahun anggaran</td><td>: {{ $req->tahun }}</td></tr>
    <tr><td>Nama anggaran</td><td>: {{ $req->judul }}</td><td>Total</td><td>: <b>{{ $rp($req->total) }}</b></td></tr>
    <tr><td>Disusun oleh</td><td>: {{ $pembuat }}</td><td>Diajukan</td><td>: @if ($pengaju){{ $pengaju }}, {{ $req->diajukan_pada?->format('d/m/Y') }}@else - @endif</td></tr>
    @if ($req->keterangan)<tr><td>Keterangan</td><td colspan="3">: {{ $req->keterangan }}</td></tr>@endif
</table>

<h4>Rincian anggaran</h4>
@if ($pivot)
    <table>
        <thead>
            <tr><th>Akun</th>@for ($m = 1; $m <= 12; $m++)<th class="r">{{ mb_substr($bulan[$m], 0, 3) }}</th>@endfor<th class="r">Total</th></tr>
        </thead>
        <tbody>
            @foreach ($matriks['rows'] as $r)
                <tr>
                    <td>{{ $r['kode'] }} - {{ $r['nama'] }}</td>
                    @for ($m = 1; $m <= 12; $m++)<td class="r">{{ $r['bulan'][$m] === null ? '' : number_format((float) $r['bulan'][$m], 0, ',', '.') }}</td>@endfor
                    <td class="r"><b>{{ number_format((float) $r['total'], 0, ',', '.') }}</b></td>
                </tr>
            @endforeach
            <tr class="tot">
                <td>Total</td>
                @for ($m = 1; $m <= 12; $m++)<td class="r">{{ (float) $matriks['total_bulan'][$m] == 0 ? '' : number_format((float) $matriks['total_bulan'][$m], 0, ',', '.') }}</td>@endfor
                <td class="r">{{ number_format((float) $matriks['total'], 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>
    <div class="small">Angka dalam Rupiah penuh.</div>
@else
    <table>
        <thead><tr><th>Akun</th><th>Bulan</th><th class="r">Nominal</th><th>Catatan</th></tr></thead>
        <tbody>
            @foreach ($daftar as $l)
                <tr><td>{{ $l['akun'] }}</td><td>{{ $bulan[$l['periode']] ?? $l['periode'] }}</td><td class="r">{{ $rp($l['nominal']) }}</td><td>{{ $l['catatan'] }}</td></tr>
            @endforeach
            <tr class="tot"><td colspan="2">Total</td><td class="r">{{ $rp($matriks['total']) }}</td><td></td></tr>
        </tbody>
    </table>
@endif

@if ($lampiran !== [])
    <h4>Lampiran</h4>
    <div>@foreach ($lampiran as $i => $n){{ $i + 1 }}. {{ $n }}@if (! $loop->last); @endif @endforeach</div>
@endif

@if ($riwayat !== [])
    <h4>Jejak persetujuan (pengajuan ke-{{ $req->ronde }})</h4>
    <table>
        <thead><tr><th>Tahap</th><th>Status</th><th>Oleh</th><th>Waktu</th><th>Catatan</th></tr></thead>
        <tbody>
            @foreach ($riwayat as $s)
                <tr><td>{{ $s['tahap'] }}</td><td>{{ ucfirst($s['status']) }}</td><td>{{ $s['oleh'] ?? '-' }}</td><td>{{ $s['tanggal'] ?? '-' }}</td><td>{{ $s['catatan'] }}</td></tr>
            @endforeach
        </tbody>
    </table>
@endif

@if ($tanda_tangan !== [])
    <table class="sign" style="margin-top:18px; page-break-inside: avoid;">
        <tr>
            @foreach ($tanda_tangan as $t)
                <td>
                    <div>{{ $t['label'] }}</div>
                    <div class="space"></div>
                    <div class="line">{{ $t['nama'] ?? '(........................)' }}</div>
                    @if ($t['tanggal'])<div class="small">{{ $t['tanggal'] }}</div>@endif
                    @if ($t['catatan'])<div class="small">{{ $t['catatan'] }}</div>@endif
                </td>
            @endforeach
        </tr>
    </table>
@endif
@if ($footer_teks)<div class="small" style="margin-top:12px">{{ $footer_teks }}</div>@endif
</body>
</html>
