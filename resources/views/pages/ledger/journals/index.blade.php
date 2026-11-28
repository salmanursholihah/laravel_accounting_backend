@extends('layouts.app')
@section('title', 'Jurnal Umum')
@section('content')
@php
    $tipeLabel = ['general' => 'Umum', 'correction' => 'Koreksi', 'auto' => 'Otomatis (dokumen)', 'reversal' => 'Pembalik'];
    $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
@endphp
<div class="head">
    <h2>Jurnal umum</h2>
    @if ($canCreate)
        <a href="{{ route('web.ledger.journals.create') }}" class="btn btn-brand">+ Buat jurnal</a>
    @endif
</div>

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.input name="q" label="Nomor dimulai dengan" :value="$filter['q'] ?? null" maxlength="50" />
        <x-form.select name="tipe" label="Jenis jurnal" :options="$tipeLabel" :value="$filter['tipe'] ?? null" placeholder="Semua jenis" />
        <x-form.input name="dari" label="Dari tanggal" type="date" :value="$filter['dari'] ?? null" />
        <x-form.input name="sampai" label="Sampai tanggal" type="date" :value="$filter['sampai'] ?? null" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button><a href="{{ route('web.ledger.journals.index') }}" class="btn">Atur ulang</a></div>
</form>

<x-table>
    <x-slot:head>
        <tr><th>Nomor</th><th>Tanggal</th><th>Jenis</th><th>Memo</th><th class="r">Total debit</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $r)
        <tr>
            <td><b>{{ $r->nomor }}</b></td>
            <td>{{ $r->tanggal->format('d/m/Y') }}</td>
            <td>{{ $tipeLabel[$r->tipe] ?? $r->tipe }}</td>
            <td>{{ $r->memo ?: '—' }}</td>
            <td class="r">{{ $rp($r->total_debit) }}</td>
            <td>
                @if ($r->tipe === 'reversal')
                    <x-ui.badge tone="off">Pembalik</x-ui.badge>
                @elseif ($r->dibalik_oleh_id)
                    <x-ui.badge tone="off">Void</x-ui.badge>
                @else
                    <x-ui.badge tone="ok">Posted</x-ui.badge>
                @endif
            </td>
            <td class="r"><a href="{{ route('web.ledger.journals.show', $r->id) }}" class="btn btn-sm">Buka</a></td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty">Belum ada jurnal.</td></tr>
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
