@extends('layouts.app')
@section('title', $s['judul'] . ' ' . ($d->nomor ?: '(Draft)'))
@section('content')
@php
    $statusLabel = ['draft' => 'Draft', 'pending_approval' => 'Menunggu persetujuan', 'posted' => 'Diposting', 'void' => 'Void'];
    $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
@endphp
<div class="head">
    <h2>{{ $s['judul'] }} {{ $d->nomor ?: '(belum bernomor)' }}</h2>
    <div>
        <x-ui.badge :tone="$d->status === 'posted' ? 'ok' : 'off'">{{ $statusLabel[$d->status] ?? $d->status }}</x-ui.badge>
        <a href="{{ route("web.alloc.{$doc}.index") }}" class="btn btn-sm">Kembali ke daftar</a>
    </div>
</div>

<div class="card">
    <div class="grid2">
        <div class="field"><span class="label">Tanggal</span><div>{{ $d->tanggal->format('d/m/Y') }}</div></div>
        <div class="field"><span class="label">{{ $s['party_label'] }}</span><div>{{ $contacts[$d->contact_id] ?? '—' }}</div></div>
        <div class="field"><span class="label">{{ $s['bank_label'] }}</span><div>{{ $banks[$d->{$s['bank_col']}] ?? '—' }}</div></div>
        <div class="field"><span class="label">Nominal</span><div><b>{{ $rp($d->nominal) }}</b></div></div>
        @if ($s['kind'] === 'dp')
            <div class="field"><span class="label">{{ $s['order_label'] }}</span><div>{{ $orderNo ?: '—' }}</div></div>
        @endif
        <div class="field"><span class="label">Memo</span><div>{{ $d->memo ?: '—' }}</div></div>
        @if ($d->status === 'void')
            <div class="field"><span class="label">Alasan void</span><div>{{ $d->alasan_void ?: '—' }}</div></div>
        @endif
    </div>
</div>

@if ($s['kind'] === 'alloc')
    <h3 style="margin:1rem 0 .5rem">Alokasi ke faktur</h3>
    <x-table>
        <x-slot:head>
            <tr><th>Faktur</th><th class="r">Nominal dialokasikan</th></tr>
        </x-slot:head>
        @forelse ($d->allocations as $a)
            <tr>
                <td>{{ $nums[$a->{$s['alloc_key']}] ?? ('#' . $a->{$s['alloc_key']}) }}</td>
                <td class="r">{{ $rp($a->nominal_dialokasikan) }}</td>
            </tr>
        @empty
            <tr><td colspan="2" class="empty">{{ $d->status === 'draft' ? 'Belum ada alokasi: dihitung otomatis saat Posting (jatuh tempo terlama dulu).' : 'Tidak ada alokasi tercatat.' }}</td></tr>
        @endforelse
    </x-table>
@endif

<div class="actions" style="margin-top:1rem; flex-wrap:wrap">
    @if ($can['update'])
        <a href="{{ route("web.alloc.{$doc}.edit", $d->id) }}" class="btn">Ubah</a>
    @endif
    @if ($can['post'])
        <form method="POST" action="{{ route("web.alloc.{$doc}.post", $d->id) }}" class="inline"
              onsubmit="return confirm('Posting dokumen ini? Nomor dan jurnal akan dibuat, dan dokumen tidak bisa diubah lagi.')">
            @csrf
            <button type="submit" class="btn btn-brand">Posting</button>
        </form>
    @endif
    @if ($can['delete'])
        <form method="POST" action="{{ route("web.alloc.{$doc}.destroy", $d->id) }}" class="inline" onsubmit="return confirm('Hapus draft ini?')">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger">Hapus draft</button>
        </form>
    @endif
</div>

@if ($can['void'])
    <form method="POST" action="{{ route("web.alloc.{$doc}.void", $d->id) }}" class="card" style="margin-top:1rem"
          onsubmit="return confirm('Batalkan (Void) dokumen ini? Jurnal pembalik akan dibuat dan alokasi dilepas.')">
        @csrf
        <x-form.input name="alasan" label="Alasan pembatalan (Void)" maxlength="400" />
        <div class="actions"><button type="submit" class="btn btn-danger">Void dokumen</button></div>
    </form>
@endif
@endsection
