@extends('layouts.app')
@section('title', 'Laba Rugi')
@section('content')
@include('pages.reports._style')
@php
    $cmp = ! empty($f['bandingkan']);
    $drill = fn ($r) => null;
    if ($canDrill && $data) {
        $drill = fn ($r) => ! empty($r['account_id'])
            ? route('web.reports.account-history', ['account_id' => $r['account_id'], 'dari' => $data['periode']['dari'], 'sampai' => $data['periode']['sampai']])
            : null;
    }
@endphp
<div class="head"><h2>Laba Rugi</h2><div class="actions no-print">@include('pages.reports._export_buttons', ['slug' => 'laba-rugi'])<button type="button" class="btn btn-sm" onclick="window.print()">Cetak</button></div></div>
<form method="GET" class="card no-print" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.select name="dari_period_id" label="Dari periode" :options="$periods" :value="$f['dari_period_id'] ?? null" />
        <x-form.select name="sampai_period_id" label="Sampai periode" :options="$periods" :value="$f['sampai_period_id'] ?? null" />
        <x-form.select name="mode" label="Tampilan" :options="['rinci' => 'Rinci (tiap akun)', 'ringkas' => 'Ringkas (per akun induk)']" :value="$f['mode']" />
        <x-form.select name="bandingkan" label="Bandingkan dengan" :options="['sebelumnya' => 'Periode sebelumnya', 'tahun_lalu' => 'Tahun lalu']" :value="$f['bandingkan'] ?? null" placeholder="Tanpa pembanding" />
    </div>
    <div class="actions"><button type="submit" class="btn btn-brand">Tampilkan</button></div>
</form>
@if (! $data)
    @include('pages.reports._no_period')
@else
    <div class="rpt-print-title"><b>{{ $activeCompany->nama ?? '' }}</b><br>Laba Rugi {{ \App\Support\Web\Fmt::tgl($data['periode']['dari']) }} s.d. {{ \App\Support\Web\Fmt::tgl($data['periode']['sampai']) }}</div>
    <p style="margin:0 0 .6rem">Periode {{ \App\Support\Web\Fmt::tgl($data['periode']['dari']) }} s.d. {{ \App\Support\Web\Fmt::tgl($data['periode']['sampai']) }}
        @if ($data['pembanding']) &middot; pembanding {{ \App\Support\Web\Fmt::tgl($data['pembanding']['dari']) }} s.d. {{ \App\Support\Web\Fmt::tgl($data['pembanding']['sampai']) }}@endif</p>
    @if ($data['catatan'])<div class="alert alert-err">{{ $data['catatan'] }}</div>@endif
    @if ($data['pendapatan']['rows'] === [] && $data['hpp']['rows'] === [] && $data['beban_operasional']['rows'] === [] && $data['pendapatan_lain']['rows'] === [] && $data['beban_lain']['rows'] === [])
        <div class="card">
            <p class="empty">Belum ada pendapatan atau beban pada periode ini.</p>
            <div class="actions" style="justify-content:center"><a class="btn btn-brand" href="{{ route('web.ledger.journals.index') }}">Buka Jurnal Umum</a></div>
        </div>
    @else
        <div class="rpt">
            <x-table>
                <x-slot:head><tr><th>Akun</th><th class="r">Jumlah</th>@if ($cmp)<th class="r">Pembanding</th><th class="r">Selisih</th><th class="r">%</th>@endif</tr></x-slot:head>
                @include('pages.reports._stmt_rows', ['judul' => 'Pendapatan', 'sec' => $data['pendapatan']])
                @include('pages.reports._stmt_rows', ['judul' => 'Harga Pokok Penjualan', 'sec' => $data['hpp']])
                @include('pages.reports._stmt_total', ['label' => 'Laba Kotor', 'cell' => $data['laba_kotor']])
                @include('pages.reports._stmt_rows', ['judul' => 'Beban Operasional', 'sec' => $data['beban_operasional']])
                @include('pages.reports._stmt_total', ['label' => 'Laba Usaha', 'cell' => $data['laba_usaha']])
                @include('pages.reports._stmt_rows', ['judul' => 'Pendapatan Lain', 'sec' => $data['pendapatan_lain']])
                @include('pages.reports._stmt_rows', ['judul' => 'Beban Lain', 'sec' => $data['beban_lain']])
                @include('pages.reports._stmt_total', ['label' => 'Laba Bersih', 'cell' => $data['laba_bersih']])
            </x-table>
        </div>
        @if ($canDrill)<p class="rpt-note no-print">Klik angka untuk melihat mutasi akun di Histori Akun.</p>
        @elseif ($f['mode'] === 'ringkas')<p class="rpt-note no-print">Tampilan Ringkas menggabungkan akun ke akun induk, jadi angka tidak bisa ditelusuri. Pilih Rinci untuk penelusuran.</p>@endif
    @endif
@endif
@endsection
