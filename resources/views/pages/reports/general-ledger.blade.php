@extends('layouts.app')
@section('title', 'Buku Besar')
@section('content')
@include('pages.reports._style')
@php $rp = fn ($v) => \App\Support\Web\Fmt::rp($v); @endphp
<div class="head"><h2>Buku Besar</h2><div class="actions no-print">@include('pages.reports._export_buttons', ['slug' => 'buku-besar'])<button type="button" class="btn btn-sm" onclick="window.print()">Cetak</button></div></div>
<form method="GET" class="card no-print" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.input name="dari" label="Dari tanggal" type="date" :value="$f['dari']" />
        <x-form.input name="sampai" label="Sampai tanggal" type="date" :value="$f['sampai']" />
        <x-form.checkbox name="termasuk_penutup" label="Sertakan jurnal penutup" :checked="$penutup" />
    </div>
    <div class="actions"><button type="submit" class="btn btn-brand">Tampilkan</button></div>
</form>
<div class="rpt-print-title"><b>{{ $activeCompany->nama ?? '' }}</b><br>Buku Besar {{ \App\Support\Web\Fmt::tgl($data['periode']['dari']) }} s.d. {{ \App\Support\Web\Fmt::tgl($data['periode']['sampai']) }}</div>
<p style="margin:0 0 .6rem">Periode {{ \App\Support\Web\Fmt::tgl($data['periode']['dari']) }} s.d. {{ \App\Support\Web\Fmt::tgl($data['periode']['sampai']) }}. Saldo ditampilkan menurut saldo normal akun.</p>
@if ($data['rows'] === [] && empty($f['cursor']))
    <div class="card">
        <p class="empty">Tidak ada mutasi pada rentang tanggal ini.</p>
        <div class="actions" style="justify-content:center"><a class="btn btn-brand" href="{{ route('web.ledger.journals.index') }}">Buka Jurnal Umum</a></div>
    </div>
@else
    <div class="rpt">
        <x-table>
            <x-slot:head><tr><th>Kode</th><th>Akun</th><th class="r">Saldo Awal</th><th class="r">Debit</th><th class="r">Kredit</th><th class="r">Saldo Akhir</th><th>Saldo normal</th></tr></x-slot:head>
            @foreach ($data['rows'] as $r)
                <tr>
                    <td>@if ($canDrill)<a href="{{ route('web.reports.account-history', ['account_id' => $r['account_id'], 'dari' => $f['dari'], 'sampai' => $f['sampai']]) }}">{{ $r['kode'] }}</a>@else{{ $r['kode'] }}@endif</td>
                    <td>{{ $r['nama'] }}</td>
                    <td class="r">{{ $rp($r['saldo_awal']) }}</td>
                    <td class="r">{{ (float) $r['debit'] != 0 ? $rp($r['debit']) : '' }}</td>
                    <td class="r">{{ (float) $r['kredit'] != 0 ? $rp($r['kredit']) : '' }}</td>
                    <td class="r"><b>{{ $rp($r['saldo_akhir']) }}</b></td>
                    <td>{{ $r['saldo_normal'] === 'debit' ? 'Debit' : 'Kredit' }}</td>
                </tr>
            @endforeach
        </x-table>
    </div>
    <div class="actions no-print" style="margin-top:1rem">
        @if (! empty($f['cursor']))<a class="btn btn-sm" href="{{ request()->fullUrlWithQuery(['cursor' => null]) }}">&laquo; Halaman pertama</a>@endif
        @if ($data['next_cursor'])<a class="btn btn-sm" href="{{ request()->fullUrlWithQuery(['cursor' => $data['next_cursor']]) }}">Berikutnya &raquo;</a>@endif
    </div>
    @if ($canDrill)<p class="rpt-note no-print">Klik kode akun untuk melihat mutasinya di Histori Akun.</p>@endif
@endif
@endsection
