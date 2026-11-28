@extends('layouts.app')
@section('title', 'Neraca Saldo')
@section('content')
@include('pages.reports._style')
@php $rp = fn ($v) => \App\Support\Web\Fmt::rp($v); @endphp
<div class="head"><h2>Neraca Saldo</h2><div class="actions no-print">@include('pages.reports._export_buttons', ['slug' => 'neraca-saldo'])<button type="button" class="btn btn-sm" onclick="window.print()">Cetak</button></div></div>
<form method="GET" class="card no-print" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.select name="period_id" label="Periode" :options="$periods" :value="$f['period_id'] ?? null" />
        <x-form.checkbox name="termasuk_penutup" label="Sertakan jurnal penutup" :checked="$penutup" />
    </div>
    <div class="actions"><button type="submit" class="btn btn-brand">Tampilkan</button></div>
</form>
@if (! $data)
    @include('pages.reports._no_period')
@else
    <div class="rpt-print-title"><b>{{ $activeCompany->nama ?? '' }}</b><br>Neraca Saldo {{ \App\Support\Web\Fmt::tgl($data['periode']['mulai']) }} s.d. {{ \App\Support\Web\Fmt::tgl($data['periode']['selesai']) }}</div>
    <p style="margin:0 0 .6rem">Periode {{ \App\Support\Web\Fmt::tgl($data['periode']['mulai']) }} s.d. {{ \App\Support\Web\Fmt::tgl($data['periode']['selesai']) }} &middot;
        @if ($data['seimbang'])
            <span class="st-ok">&#10004; Seimbang (total debit = total kredit)</span>
        @else
            <span class="st-bad">&#10006; Tidak seimbang, selisih {{ $rp($data['selisih']) }}</span>
        @endif
    </p>
    @if ($data['rows'] === [])
        <div class="card">
            <p class="empty">Belum ada saldo atau mutasi pada periode ini.</p>
            <div class="actions" style="justify-content:center"><a class="btn btn-brand" href="{{ route('web.ledger.journals.index') }}">Buka Jurnal Umum</a></div>
        </div>
    @else
        <div class="rpt">
            <x-table>
                <x-slot:head><tr><th>Kode</th><th>Akun</th><th class="r">Awal Debit</th><th class="r">Awal Kredit</th><th class="r">Mutasi Debit</th><th class="r">Mutasi Kredit</th><th class="r">Akhir Debit</th><th class="r">Akhir Kredit</th></tr></x-slot:head>
                @foreach ($data['rows'] as $r)
                    <tr>
                        <td>@if ($canDrill)<a href="{{ route('web.reports.account-history', ['account_id' => $r['account_id'], 'dari' => $data['periode']['mulai'], 'sampai' => $data['periode']['selesai']]) }}">{{ $r['kode'] }}</a>@else{{ $r['kode'] }}@endif</td>
                        <td>{{ $r['nama'] }}</td>
                        @foreach (['awal_debit', 'awal_kredit', 'mutasi_debit', 'mutasi_kredit', 'akhir_debit', 'akhir_kredit'] as $k)
                            <td class="r">{{ (float) $r[$k] != 0 ? $rp($r[$k]) : '' }}</td>
                        @endforeach
                    </tr>
                @endforeach
                <tr class="tot">
                    <td colspan="2">Total</td>
                    @foreach (['awal_debit', 'awal_kredit', 'mutasi_debit', 'mutasi_kredit', 'akhir_debit', 'akhir_kredit'] as $k)
                        <td class="r">{{ $rp($data['total'][$k]) }}</td>
                    @endforeach
                </tr>
            </x-table>
        </div>
        @if ($canDrill)<p class="rpt-note no-print">Klik kode akun untuk melihat mutasinya di Histori Akun.</p>@endif
    @endif
@endif
@endsection
