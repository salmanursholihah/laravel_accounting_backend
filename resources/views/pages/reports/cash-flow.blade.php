@extends('layouts.app')
@section('title', 'Arus Kas')
@section('content')
@include('pages.reports._style')
@php
    $rp = fn ($v) => \App\Support\Web\Fmt::rp($v);
    $nama = ['operasi' => 'Aktivitas Operasi', 'investasi' => 'Aktivitas Investasi', 'pendanaan' => 'Aktivitas Pendanaan'];
    $kosong = true;
    foreach ($data['aktivitas'] as $a) {
        if ((float) $a['masuk'] != 0 || (float) $a['keluar'] != 0) { $kosong = false; }
    }
@endphp
<div class="head"><h2>Arus Kas</h2><div class="actions no-print">@include('pages.reports._export_buttons', ['slug' => 'arus-kas'])<button type="button" class="btn btn-sm" onclick="window.print()">Cetak</button></div></div>
<form method="GET" class="card no-print" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.input name="dari" label="Dari tanggal" type="date" :value="$f['dari']" />
        <x-form.input name="sampai" label="Sampai tanggal" type="date" :value="$f['sampai']" />
        <x-form.select name="mode" label="Tampilan" :options="['ringkas' => 'Ringkas', 'rinci' => 'Rinci (per akun lawan)']" :value="$f['mode']" />
    </div>
    <div class="actions"><button type="submit" class="btn btn-brand">Tampilkan</button></div>
</form>
<div class="rpt-print-title"><b>{{ $activeCompany->nama ?? '' }}</b><br>Arus Kas {{ \App\Support\Web\Fmt::tgl($data['periode']['dari']) }} s.d. {{ \App\Support\Web\Fmt::tgl($data['periode']['sampai']) }}</div>
<p style="margin:0 0 .6rem">Metode langsung, dibaca dari jurnal yang menyentuh akun kas dan bank. Periode {{ \App\Support\Web\Fmt::tgl($data['periode']['dari']) }} s.d. {{ \App\Support\Web\Fmt::tgl($data['periode']['sampai']) }}.</p>
@if ((float) $data['selisih_cek'] != 0)
    <div class="alert alert-err">&#10006; Selisih pemeriksaan {{ $rp($data['selisih_cek']) }}: ada jurnal kas yang belum terklasifikasi. Hubungi akuntan sebelum memakai laporan ini.</div>
@endif
@if ($kosong && (float) $data['saldo_awal'] == 0 && (float) $data['saldo_akhir'] == 0)
    <div class="card">
        <p class="empty">Belum ada pergerakan kas pada rentang tanggal ini.</p>
        <div class="actions" style="justify-content:center"><a class="btn btn-brand" href="{{ route('web.docs.cash_receipt.index') }}">Buka Penerimaan Kas</a></div>
    </div>
@else
    <div class="rpt">
        <x-table>
            <x-slot:head><tr><th>Keterangan</th><th class="r">Masuk</th><th class="r">Keluar</th><th class="r">Bersih</th></tr></x-slot:head>
            <tr class="sec"><td colspan="3">Saldo kas dan bank awal</td><td class="r">{{ $rp($data['saldo_awal']) }}</td></tr>
            @foreach ($nama as $k => $judul)
                @php $a = $data['aktivitas'][$k]; @endphp
                <tr class="sec"><td colspan="4">{{ $judul }}</td></tr>
                @if ($f['mode'] === 'rinci')
                    @forelse ($a['rincian'] as $r)
                        <tr><td class="sub"><span class="kode">{{ $r['kode'] }}</span>{{ $r['nama'] }}</td><td class="r"></td><td class="r"></td><td class="r {{ (float) $r['efek_kas'] < 0 ? 'neg' : '' }}">{{ $rp($r['efek_kas']) }}</td></tr>
                    @empty
                        <tr><td class="sub" colspan="4"><span class="rpt-note">Tidak ada pergerakan.</span></td></tr>
                    @endforelse
                @endif
                <tr class="tot"><td>Kas bersih {{ strtolower($judul) }}</td><td class="r">{{ $rp($a['masuk']) }}</td><td class="r">{{ $rp($a['keluar']) }}</td><td class="r {{ (float) $a['bersih'] < 0 ? 'neg' : '' }}">{{ $rp($a['bersih']) }}</td></tr>
            @endforeach
            <tr class="tot"><td colspan="3">Kenaikan (penurunan) bersih kas</td><td class="r {{ (float) $data['kenaikan_bersih'] < 0 ? 'neg' : '' }}">{{ $rp($data['kenaikan_bersih']) }}</td></tr>
            <tr class="tot"><td colspan="3">Saldo kas dan bank akhir</td><td class="r">{{ $rp($data['saldo_akhir']) }}</td></tr>
        </x-table>
    </div>
    <p class="rpt-note">Pengelompokan aktivitas memakai aturan bawaan sistem (berdasarkan tipe dan sub-tipe akun lawan). Transfer antar kas/bank tidak tampil; biaya admin tampil sebagai kas keluar.</p>
@endif
@endsection
