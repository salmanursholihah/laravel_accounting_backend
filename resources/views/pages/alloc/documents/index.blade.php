@extends('layouts.app')
@section('title', $s['judul'])
@section('content')
@php
    $statusLabel = ['draft' => 'Draft', 'pending_approval' => 'Menunggu persetujuan', 'posted' => 'Diposting', 'void' => 'Void'];
    $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
@endphp
<div class="head">
    <h2>{{ $s['judul'] }}</h2>
    @if ($canCreate)
        <a href="{{ route("web.alloc.{$doc}.create") }}" class="btn btn-brand">+ Buat {{ $s['judul'] }}</a>
    @endif
</div>

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.input name="q" label="Nomor dimulai dengan" :value="$filter['q'] ?? null" maxlength="50" />
        <x-form.select name="status" label="Status" :options="$statusLabel" :value="$filter['status'] ?? null" placeholder="Semua status" />
        <x-form.input name="dari" label="Dari tanggal" type="date" :value="$filter['dari'] ?? null" />
        <x-form.input name="sampai" label="Sampai tanggal" type="date" :value="$filter['sampai'] ?? null" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button><a href="{{ route("web.alloc.{$doc}.index") }}" class="btn">Atur ulang</a></div>
</form>

<x-table>
    <x-slot:head>
        <tr><th>Nomor</th><th>Tanggal</th><th>{{ $s['party_label'] }}</th><th>Rekening</th><th class="r">Nominal</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $r)
        <tr>
            <td><b>{{ $r->nomor ?: '(belum bernomor)' }}</b></td>
            <td>{{ $r->tanggal->format('d/m/Y') }}</td>
            <td>{{ $contacts[$r->contact_id] ?? '—' }}</td>
            <td>{{ $banks[$r->{$s['bank_col']}] ?? '—' }}</td>
            <td class="r">{{ $rp($r->nominal) }}</td>
            <td><x-ui.badge :tone="$r->status === 'posted' ? 'ok' : 'off'">{{ $statusLabel[$r->status] ?? $r->status }}</x-ui.badge></td>
            <td class="r"><a href="{{ route("web.alloc.{$doc}.show", $r->id) }}" class="btn btn-sm">Buka</a></td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty">Belum ada dokumen.</td></tr>
    @endforelse
</x-table>

@if ($rows->hasPages())
    <div class="actions" style="margin-top:1rem">
        @if ($rows->previousPageUrl()) <a class="btn btn-sm" href="{{ $rows->previousPageUrl() }}">&laquo; Sebelumnya</a> @endif
        <span class="hint" style="align-self:center">Halaman {{ $rows->currentPage() }} dari {{ $rows->lastPage() }}</span>
        @if ($rows->nextPageUrl()) <a class="btn btn-sm" href="{{ $rows->nextPageUrl() }}">Berikutnya &raquo;</a> @endif
    </div>
@endif
@endsection
