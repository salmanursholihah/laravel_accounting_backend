@extends('layouts.app')
@section('title', $s['judul'])
@section('content')
@php
    $statusLabel = ['draft' => 'Draft', 'pending_approval' => 'Menunggu persetujuan', 'posted' => 'Diposting', 'void' => 'Void'];
    $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
@endphp
<div class="head">
    <h2>{{ $s['judul'] }}</h2>
    @if ($canCreate)<a href="{{ route("web.fa-docs.{$doc}.create") }}" class="btn btn-brand">+ Buat {{ $s['judul'] }}</a>@endif
</div>
<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.select name="asset_id" label="Aset" :options="$assets" :value="$f['asset_id'] ?? null" placeholder="Semua aset" />
        <x-form.select name="status" label="Status" :options="$statusLabel" :value="$f['status'] ?? null" placeholder="Semua status" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button><a href="{{ route("web.fa-docs.{$doc}.index") }}" class="btn">Atur ulang</a></div>
</form>
<x-table>
    <x-slot:head>
        <tr><th>Nomor</th><th>Tanggal</th><th>Aset</th><th class="r">{{ $s['amount_label'] }}</th><th>Alasan</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $r)
        <tr>
            <td><b>{{ $r['nomor'] ?: '(belum bernomor)' }}</b></td>
            <td>{{ \Carbon\Carbon::parse($r['tanggal'])->format('d/m/Y') }}</td>
            <td>{{ $r['asset']['kode'] }} - {{ $r['asset']['nama'] }}</td>
            <td class="r">{{ $rp($r[$s['amount']]) }}</td>
            <td>{{ $r['alasan'] }}</td>
            <td><x-ui.badge :tone="$r['status'] === 'posted' ? 'ok' : 'off'">{{ $statusLabel[$r['status']] ?? $r['status'] }}</x-ui.badge></td>
            <td class="r"><a href="{{ route("web.fa-docs.{$doc}.show", $r['id']) }}" class="btn btn-sm">Buka</a></td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty">Belum ada dokumen.</td></tr>
    @endforelse
</x-table>
@if ($next)
    <div class="actions" style="margin-top:1rem"><a class="btn btn-sm" href="{{ request()->fullUrlWithQuery(['before_id' => $next]) }}">Berikutnya &raquo;</a></div>
@endif
@endsection
