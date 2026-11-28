@extends('layouts.app')
@section('title', 'Rekening Koran')
@section('content')
@php $rp = fn ($v) => number_format((float) $v, 2, ',', '.'); @endphp
<div class="head">
    <h2>Rekening Koran</h2>
    @if ($can['create'])<a href="{{ route('web.cashbank.statements.create') }}" class="btn btn-brand">+ Impor rekening koran</a>@endif
</div>
<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2"><x-form.select name="bank_account_id" label="Rekening" :options="$banks" :value="$f['bank_account_id'] ?? null" placeholder="Semua rekening" /></div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button><a href="{{ route('web.cashbank.statements.index') }}" class="btn">Atur ulang</a></div>
</form>
<x-table>
    <x-slot:head>
        <tr><th>Rekening</th><th>Periode</th><th class="r">Saldo awal</th><th class="r">Saldo akhir</th><th class="r">Baris</th><th>Rekonsiliasi</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $r)
        <tr>
            <td>{{ $r['nama_bank'] }} {{ $r['no_rekening'] }}</td>
            <td>{{ \Carbon\Carbon::parse($r['periode_mulai'])->format('d/m/Y') }} - {{ \Carbon\Carbon::parse($r['periode_selesai'])->format('d/m/Y') }}</td>
            <td class="r">{{ $rp($r['saldo_awal']) }}</td>
            <td class="r">{{ $rp($r['saldo_akhir']) }}</td>
            <td class="r">{{ $r['jumlah_baris'] }}</td>
            <td>
                @if ($r['rekonsiliasi_id'])
                    <a href="{{ route('web.cashbank.recon.show', $r['rekonsiliasi_id']) }}">{{ ucfirst(str_replace('_', ' ', $r['rekonsiliasi_status'])) }}</a>
                @else
                    Belum
                @endif
            </td>
            <td class="r"><a href="{{ route('web.cashbank.statements.show', $r['id']) }}" class="btn btn-sm">Buka</a></td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty">Belum ada rekening koran.</td></tr>
    @endforelse
</x-table>
@if ($next)
    <div class="actions" style="margin-top:1rem"><a class="btn btn-sm" href="{{ request()->fullUrlWithQuery(['before_id' => $next]) }}">Berikutnya &raquo;</a></div>
@endif
@endsection
