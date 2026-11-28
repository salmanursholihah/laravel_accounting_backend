@extends('layouts.app')
@section('title', 'Histori Akun')
@section('content')
<div class="head"><h2>Histori Akun</h2><div class="actions no-print">@include('pages.reports._export_buttons', ['slug' => 'histori-akun'])</div></div>
<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.select name="account_id" label="Akun" :options="$accounts" :value="$f['account_id'] ?? null" placeholder="— Pilih akun —" />
        <x-form.input name="dari" label="Dari tanggal" type="date" :value="$f['dari']" />
        <x-form.input name="sampai" label="Sampai tanggal" type="date" :value="$f['sampai']" />
        <x-form.checkbox name="termasuk_penutup" label="Sertakan jurnal penutup" :checked="$penutup" />
    </div>
    <div class="actions"><button type="submit" class="btn btn-brand">Tampilkan</button></div>
</form>
@if ($error)<div class="card"><p class="empty">{{ $error }}</p></div>@endif
@if ($data)
@php $rp = fn ($v) => number_format((float) $v, 2, ',', '.'); @endphp
<div class="card">
    <div class="grid2">
        <div class="field"><span class="label">Akun</span><div><b>{{ $data['account']['kode'] }} - {{ $data['account']['nama'] }}</b></div></div>
        <div class="field"><span class="label">Saldo awal</span><div>{{ $rp($data['saldo_awal']) }}</div></div>
        <div class="field"><span class="label">Total debit / kredit</span><div>{{ $rp($data['total_debit']) }} / {{ $rp($data['total_kredit']) }}</div></div>
        <div class="field"><span class="label">Saldo akhir</span><div><b>{{ $rp($data['saldo_akhir']) }}</b></div></div>
    </div>
</div>
<x-table>
    <x-slot:head><tr><th>Tanggal</th><th>Jurnal</th><th>Memo</th><th class="r">Debit</th><th class="r">Kredit</th><th class="r">Saldo</th></tr></x-slot:head>
    @forelse ($data['rows'] as $r)
        <tr>
            <td>{{ \Carbon\Carbon::parse($r['tanggal'])->format('d/m/Y') }}</td>
            <td><a href="{{ route('web.ledger.journals.show', $r['journal_id']) }}">{{ $r['nomor'] }}</a></td>
            <td>{{ $r['memo'] ?: '—' }}</td>
            <td class="r">{{ (float) $r['debit'] ? $rp($r['debit']) : '' }}</td>
            <td class="r">{{ (float) $r['kredit'] ? $rp($r['kredit']) : '' }}</td>
            <td class="r">{{ $rp($r['saldo']) }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty">Tidak ada mutasi pada periode ini.</td></tr>
    @endforelse
</x-table>
@if ($data['next_cursor'])
    <div class="actions" style="margin-top:1rem"><a class="btn btn-sm" href="{{ request()->fullUrlWithQuery(['cursor' => $data['next_cursor']]) }}">Berikutnya &raquo;</a></div>
@endif
@elseif (! $error)
    <div class="card"><p class="empty">Pilih akun dan periode, lalu tekan Tampilkan.</p></div>
@endif
@endsection
