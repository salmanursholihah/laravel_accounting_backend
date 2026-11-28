@extends('layouts.app')
@section('title', 'Neraca')
@section('content')
@include('pages.reports._style')
@php
    $cmp = ! empty($f['bandingkan']);
    $drill = fn ($r) => null;
    if ($canDrill && $range) {
        $drill = fn ($r) => ! empty($r['account_id'])
            ? route('web.reports.account-history', ['account_id' => $r['account_id'], 'dari' => $range[0], 'sampai' => $range[1]])
            : null;
    }
@endphp
<div class="head"><h2>Neraca</h2><div class="actions no-print">@include('pages.reports._export_buttons', ['slug' => 'neraca'])<button type="button" class="btn btn-sm" onclick="window.print()">Cetak</button></div></div>
<form method="GET" class="card no-print" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.select name="period_id" label="Per akhir periode" :options="$periods" :value="$f['period_id'] ?? null" />
        <x-form.select name="mode" label="Tampilan" :options="['rinci' => 'Rinci (tiap akun)', 'ringkas' => 'Ringkas (per akun induk)']" :value="$f['mode']" />
        <x-form.select name="bandingkan" label="Bandingkan dengan" :options="['sebelumnya' => 'Periode sebelumnya', 'tahun_lalu' => 'Tahun lalu']" :value="$f['bandingkan'] ?? null" placeholder="Tanpa pembanding" />
    </div>
    <div class="actions"><button type="submit" class="btn btn-brand">Tampilkan</button></div>
</form>
@if (! $data)
    @include('pages.reports._no_period')
@else
    <div class="rpt-print-title"><b>{{ $activeCompany->nama ?? '' }}</b><br>Neraca per {{ \App\Support\Web\Fmt::tgl($data['per_tanggal']) }}</div>
    <p style="margin:0 0 .6rem">
        Per {{ \App\Support\Web\Fmt::tgl($data['per_tanggal']) }} &middot;
        @if ($data['seimbang'])
            <span class="st-ok">&#10004; Seimbang (aset = kewajiban + ekuitas)</span>
        @else
            <span class="st-bad">&#10006; Tidak seimbang, selisih {{ \App\Support\Web\Fmt::rp($data['selisih']) }}</span>
        @endif
    </p>
    @if ($data['catatan'])<div class="alert alert-err">{{ $data['catatan'] }}</div>@endif
    @if ($data['aset']['rows'] === [] && $data['kewajiban']['rows'] === [] && $data['ekuitas']['rows'] === [])
        <div class="card">
            <p class="empty">Belum ada saldo pada periode ini.</p>
            <div class="actions" style="justify-content:center"><a class="btn btn-brand" href="{{ route('web.ledger.journals.index') }}">Buka Jurnal Umum</a></div>
        </div>
    @else
        <div class="rpt">
            <x-table>
                <x-slot:head><tr><th>Akun</th><th class="r">Jumlah</th>@if ($cmp)<th class="r">Pembanding</th><th class="r">Selisih</th><th class="r">%</th>@endif</tr></x-slot:head>
                @include('pages.reports._stmt_rows', ['judul' => 'Aset', 'sec' => $data['aset']])
                @include('pages.reports._stmt_rows', ['judul' => 'Kewajiban', 'sec' => $data['kewajiban']])
                @include('pages.reports._stmt_rows', ['judul' => 'Ekuitas', 'sec' => $data['ekuitas']])
            </x-table>
        </div>
        @if ($canDrill)<p class="rpt-note no-print">Klik angka untuk melihat mutasi akun di Histori Akun.</p>
        @elseif ($f['mode'] === 'ringkas')<p class="rpt-note no-print">Tampilan Ringkas menggabungkan akun ke akun induk, jadi angka tidak bisa ditelusuri. Pilih Rinci untuk penelusuran.</p>@endif
    @endif
@endif
@endsection
