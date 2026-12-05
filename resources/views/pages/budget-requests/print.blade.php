{{-- PDF RAB (DomPDF). Khusus PDF: warna tetap, tanpa flex/grid/variabel CSS. Data dari BudgetRequestPrinter::data(). --}}
@php
    $rp = fn ($v) => \App\Support\Web\Fmt::rp($v);
    $warna = ['ok' => ['#E3F3E8', '#1E6B38'], 'warn' => ['#FFF1D6', '#8A5A00'], 'bad' => ['#FBE3E3', '#9B1C1C'], 'off' => ['#ECEFEE', '#444444']][$banner['tone']];
    $kecil = ($pivot || $dokumen) ? '7pt' : '8.5pt';
    $angka = fn ($v) => number_format((float) $v, 0, ',', '.');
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
    .per { font-size: 9.5pt; font-weight: bold; margin-top: 2px; }
    table.items td { border-bottom: 0; }
    table.items tr.end td { border-bottom: 1px solid #E2E6E4; }
    tr.kat td { background: #DDE6F0; font-weight: bold; border-top: 1px solid #999; border-bottom: 1px solid #999; }
    tr.sub td { font-weight: bold; background: #F2F5F2; border-top: 1px solid #777; border-bottom: 1px solid #777; }
    tr.spek td { color: #444; font-size: 0.92em; padding-top: 0; padding-bottom: 0; }
    .luar { color: #9B1C1C; font-weight: bold; border: 1px solid #9B1C1C; padding: 0 3px; font-size: 0.85em; }
    .lebih { color: #9B1C1C; font-weight: bold; }
</style>
</head>
<body>
<div class="co">{{ $perusahaan }}</div>
@if ($alamat)<div class="addr">{{ $alamat }}</div>@endif
<div class="ttl">RENCANA ANGGARAN BIAYA (RAB)</div>
@if ($dokumen)
    <div class="per">{{ $jenis === 'bulanan' ? 'RAB BULANAN - PERIODE ' . mb_strtoupper($bulan[$req->bulan] ?? (string) $req->bulan) . ' ' . $req->tahun : 'PERIODE 1 TAHUN ' . $req->tahun }}</div>
@endif
@if ($header_teks)<div class="hdr">{{ $header_teks }}</div>@endif
<div class="banner">{{ $banner['teks'] }}</div>

@if ($dokumen)
<table class="meta">
    <tr><td style="width:14%">Nomor</td><td style="width:36%">: {{ $req->nomor ?? '(belum diajukan)' }}</td><td style="width:14%">Tahun anggaran</td><td>: {{ $req->tahun }}</td></tr>
    <tr><td>Disusun oleh</td><td>: {{ $pembuat }}</td><td>@if ($jenis === 'bulanan')Bulan @else Jenis @endif</td><td>: @if ($jenis === 'bulanan'){{ $bulan[$req->bulan] ?? $req->bulan }} {{ $req->tahun }}@else RAB Tahunan @endif</td></tr>
    <tr><td>Divisi</td><td>: {{ $dokumen['divisi'] }}</td><td>Tanggal</td><td>: {{ $dokumen['tanggal'] ?? '-' }}</td></tr>
    @if ($jenis === 'bulanan')<tr><td>Acuan RAB Tahunan</td><td>: {{ $dokumen['acuan'] ?? '-' }}</td><td>Diajukan</td><td>: @if ($pengaju){{ $pengaju }}, {{ $req->diajukan_pada?->format('d/m/Y') }}@else - @endif</td></tr>@endif
    @if ($req->keterangan)<tr><td>Keterangan</td><td colspan="3">: {{ $req->keterangan }}</td></tr>@endif
</table>

@php $tahunan = $jenis === 'tahunan'; $nc = $tahunan ? 11 : 10; @endphp
<table class="items">
    <thead>
        <tr>
            <th style="width:3%">No</th><th style="width:6%">Kode Akun</th><th style="width:10%">Nama Akun</th><th style="width:8%">Jenis Pengeluaran</th>
            <th>Uraian Item / Spesifikasi</th><th class="r" style="width:5%">Volume</th><th style="width:5%">Satuan</th>
            <th class="r" style="width:9%">Harga Satuan (Rp)</th><th class="r" style="width:10%">Jumlah (Rp)</th>
            @if ($tahunan)<th style="width:6%">Bulan Rencana</th>@endif
            <th style="width:13%">Sumber Harga / Keterangan</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($dokumen['groups'] as $g)
            <tr class="kat"><td colspan="{{ $nc }}">{{ $g['huruf'] }}. {{ $g['kategori'] }}</td></tr>
            @foreach ($g['items'] as $it)
                <tr class="{{ $it['spek'] === [] ? 'end' : '' }}">
                    <td>{{ $it['no'] }}</td>
                    <td>{{ $it['kode'] ?? '-' }}</td>
                    <td>{{ $it['akun'] }}</td>
                    <td>{{ $it['jenis'] }}</td>
                    <td><b>{{ $it['uraian'] }}@if ($it['online']) *@endif</b>@if ($it['luar']) <span class="luar">DI LUAR RAB</span>@endif</td>
                    <td class="r">{{ $it['volume'] }}</td>
                    <td>{{ $it['satuan'] }}</td>
                    <td class="r">{{ $angka($it['harga']) }}</td>
                    <td class="r">{{ $angka($it['jumlah']) }}</td>
                    @if ($tahunan)<td>{{ $it['bulan'] ? ($bulan[$it['bulan']] ?? $it['bulan']) : '' }}</td>@endif
                    <td>{{ $it['sumber'] }}</td>
                </tr>
                @foreach ($it['spek'] as $sp)
                    <tr class="spek {{ $loop->last ? 'end' : '' }}"><td colspan="4"></td><td>{{ str_starts_with($sp, '-') ? $sp : '- ' . $sp }}</td><td colspan="{{ $nc - 5 }}"></td></tr>
                @endforeach
            @endforeach
            <tr class="sub"><td colspan="8" class="r">Subtotal {{ $g['huruf'] }}. {{ $g['kategori'] }}</td><td class="r">{{ $angka($g['subtotal']) }}</td><td colspan="{{ $nc - 9 }}"></td></tr>
        @endforeach
        @if ($tahunan)
            <tr class="tot"><td colspan="8" class="r">TOTAL ANGGARAN (sebelum cadangan)</td><td class="r">{{ $angka($dokumen['total']) }}</td><td colspan="{{ $nc - 9 }}"></td></tr>
            <tr><td colspan="8" class="r">Cadangan tak terduga ({{ rtrim(rtrim($dokumen['persen'], '0'), '.') ?: '0' }}%)</td><td class="r">{{ $angka($dokumen['cadangan']) }}</td><td colspan="{{ $nc - 9 }}"></td></tr>
            <tr class="tot"><td colspan="8" class="r">TOTAL ANGGARAN KESELURUHAN</td><td class="r">{{ $angka($dokumen['grand']) }}</td><td colspan="{{ $nc - 9 }}"></td></tr>
        @else
            <tr class="tot"><td colspan="8" class="r">TOTAL RAB BULANAN</td><td class="r">{{ $angka($dokumen['total']) }}</td><td colspan="{{ $nc - 9 }}"></td></tr>
            @if (bccomp($dokumen['luar_total'], '0', 4) > 0)
                <tr><td colspan="8" class="r"><span class="luar">DI LUAR RAB</span> termasuk dalam total di atas</td><td class="r">{{ $angka($dokumen['luar_total']) }}</td><td colspan="{{ $nc - 9 }}"></td></tr>
            @endif
        @endif
    </tbody>
</table>
<div class="small">Harga belum termasuk PPN. Tanda * = barang dibeli online.@if ($tahunan) Bulan rencana hanya perkiraan; bulan pengeluaran ditentukan saat item diajukan di RAB Bulanan.@else Item bertanda DI LUAR RAB tidak ada di RAB Tahunan acuan.@endif</div>

@if ($dokumen['banding'] && $dokumen['banding']['rows'] !== [])
    <h4>Perbandingan dengan RAB Tahunan</h4>
    <table>
        <thead><tr><th>Item dari RAB Tahunan</th><th class="r">Jumlah RAB (Rp)</th><th class="r">Jumlah diajukan (Rp)</th><th class="r">Selisih (Rp)</th><th>Tanda</th></tr></thead>
        <tbody>
            @foreach ($dokumen['banding']['rows'] as $b)
                <tr>
                    <td>{{ $b['uraian'] }}</td><td class="r">{{ $angka($b['rab']) }}</td><td class="r">{{ $angka($b['aktual']) }}</td><td class="r">{{ $angka($b['selisih']) }}</td>
                    <td>@if ($b['lebih'])<span class="lebih">LEBIH BESAR DARI RAB</span>@elseif ($b['sama'])Sama dengan RAB @else Lebih kecil dari RAB @endif</td>
                </tr>
            @endforeach
            <tr class="tot"><td>Total</td><td class="r">{{ $angka($dokumen['banding']['rab_total']) }}</td><td class="r">{{ $angka($dokumen['banding']['aktual_total']) }}</td><td class="r">{{ $angka($dokumen['banding']['selisih_total']) }}</td><td>@if ($dokumen['banding']['ada_lebih'])<span class="lebih">ADA ITEM MELEBIHI RAB</span>@endif</td></tr>
        </tbody>
    </table>
@endif
@else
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
