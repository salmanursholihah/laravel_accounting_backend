@extends('layouts.app')
@section('title', $judul)
@section('content')
@include('pages.reports._style')
@php
    $rp = fn ($v) => \App\Support\Web\Fmt::rp($v);
    $label = ['belum_jatuh_tempo' => 'Belum JT', 'd1_30' => '1-30 hari', 'd31_60' => '31-60 hari', 'd61_90' => '61-90 hari', 'd_lebih_90' => '>90 hari'];
    $pihak = $sisi === 'piutang' ? 'Pelanggan' : 'Pemasok';
    $rinci = $f['mode'] === 'rinci';
@endphp
<div class="head"><h2>{{ $judul }}</h2><div class="actions no-print">@include('pages.reports._export_buttons', ['slug' => ($sisi === 'piutang' ? 'umur-piutang' : 'umur-utang')])<button type="button" class="btn btn-sm" onclick="window.print()">Cetak</button></div></div>
<form method="GET" class="card no-print" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.input name="per_tanggal" label="Per tanggal" type="date" :value="$f['per_tanggal']" />
        <x-form.select name="kontak_kode" :label="$pihak" :options="$kontak" :value="$f['kontak_kode']" :placeholder="'Semua ' . strtolower($pihak)" />
        <x-form.select name="mode" label="Tampilan" :options="['ringkas' => 'Ringkas (per ' . strtolower($pihak) . ')', 'rinci' => 'Rinci (per faktur)']" :value="$f['mode']" />
    </div>
    <div class="actions"><button type="submit" class="btn btn-brand">Tampilkan</button></div>
</form>
<div class="rpt-print-title"><b>{{ $activeCompany->nama ?? '' }}</b><br>{{ $judul }} per {{ \App\Support\Web\Fmt::tgl($data['per_tanggal']) }}</div>
<p style="margin:0 0 .6rem">Per {{ \App\Support\Web\Fmt::tgl($data['per_tanggal']) }}. Sisa tagihan dihitung ulang pada tanggal ini dari pembayaran yang berlaku pada tanggal itu.</p>
@if ($data['kontak'] === [])
    <div class="card">
        <p class="empty">{{ $sisi === 'piutang' ? 'Tidak ada piutang terbuka' : 'Tidak ada utang terbuka' }} per tanggal ini.</p>
        <div class="actions" style="justify-content:center">
            <a class="btn btn-brand" href="{{ $sisi === 'piutang' ? route('web.trade.sales_invoice.index') : route('web.trade.purchase_invoice.index') }}">{{ $sisi === 'piutang' ? 'Buka Faktur Penjualan' : 'Buka Faktur Pembelian' }}</a>
        </div>
    </div>
@else
    <div class="rpt">
        <x-table>
            <x-slot:head><tr><th>{{ $pihak }}</th>@foreach ($label as $l)<th class="r">{{ $l }}</th>@endforeach<th class="r">Total</th></tr></x-slot:head>
            @foreach ($data['kontak'] as $k)
                <tr class="{{ $rinci ? 'sec' : '' }}">
                    <td>@if ($k['kode'])<span class="kode">{{ $k['kode'] }}</span>@endif{{ $k['nama'] }} <span class="rpt-note">({{ $k['jumlah_faktur'] }} faktur)</span></td>
                    @foreach ($data['bucket_keys'] as $b)<td class="r">{{ (float) $k['buckets'][$b] != 0 ? $rp($k['buckets'][$b]) : '' }}</td>@endforeach
                    <td class="r"><b>{{ $rp($k['total']) }}</b></td>
                </tr>
                @if ($rinci)
                    @foreach ($k['faktur'] as $fk)
                        <tr>
                            <td class="sub">{{ $fk['nomor'] }} <span class="rpt-note">tgl {{ \App\Support\Web\Fmt::tgl($fk['tanggal']) }}, JT {{ \App\Support\Web\Fmt::tgl($fk['jatuh_tempo']) }}@if ($fk['hari_lewat_jatuh_tempo'] > 0), lewat {{ $fk['hari_lewat_jatuh_tempo'] }} hari @endif</span></td>
                            @foreach ($data['bucket_keys'] as $b)<td class="r">{{ $fk['bucket'] === $b ? $rp($fk['sisa']) : '' }}</td>@endforeach
                            <td class="r">{{ $rp($fk['sisa']) }}</td>
                        </tr>
                    @endforeach
                @endif
            @endforeach
            <tr class="tot">
                <td>Total ({{ $data['total']['jumlah_faktur'] }} faktur)</td>
                @foreach ($data['bucket_keys'] as $b)<td class="r">{{ $rp($data['total']['buckets'][$b]) }}</td>@endforeach
                <td class="r">{{ $rp($data['total']['total']) }}</td>
            </tr>
        </x-table>
    </div>
    <p class="rpt-note">Umur dihitung dari tanggal jatuh tempo (bila kosong, tanggal faktur). Retur dan uang muka belum dikurangkan dari sisa tagihan.</p>
@endif
@endsection
