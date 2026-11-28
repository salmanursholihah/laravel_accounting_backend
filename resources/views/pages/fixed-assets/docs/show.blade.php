@extends('layouts.app')
@section('title', $s['judul'] . ' ' . ($d['nomor'] ?: '(Draft)'))
@section('content')
@php
    $statusLabel = ['draft' => 'Draft', 'pending_approval' => 'Menunggu persetujuan', 'posted' => 'Diposting', 'void' => 'Void'];
    $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
    $fmt = function ($v, $type) use ($rp, $accounts) {
        if ($v === null || $v === '') return '—';
        return match ($type) { 'money' => $rp($v), 'account' => $accounts[(int) $v] ?? '—', default => $v };
    };
@endphp
<div class="head">
    <h2>{{ $s['judul'] }} {{ $d['nomor'] ?: '(belum bernomor)' }}</h2>
    <div>
        <x-ui.badge :tone="$d['status'] === 'posted' ? 'ok' : 'off'">{{ $statusLabel[$d['status']] ?? $d['status'] }}</x-ui.badge>
        <a href="{{ route("web.fa-docs.{$doc}.index") }}" class="btn btn-sm">Kembali ke daftar</a>
    </div>
</div>

<div class="card">
    <div class="grid2">
        <div class="field"><span class="label">Tanggal</span><div>{{ \Carbon\Carbon::parse($d['tanggal'])->format('d/m/Y') }}</div></div>
        <div class="field"><span class="label">Aset</span><div>{{ $d['asset']['kode'] }} - {{ $d['asset']['nama'] }}</div></div>
        @foreach ($s['detail'] as [$label, $key, $type])
            <div class="field"><span class="label">{{ $label }}</span><div>{{ $fmt(data_get($d, $key), $type) }}</div></div>
        @endforeach
        <div class="field"><span class="label">Alasan</span><div>{{ $d['alasan'] }}</div></div>
        <div class="field"><span class="label">Memo</span><div>{{ $d['memo'] ?: '—' }}</div></div>
        @if ($d['alasan_void'])
            <div class="field"><span class="label">Alasan Void</span><div>{{ $d['alasan_void'] }}</div></div>
        @endif
    </div>
    @if ($d['status'] === 'draft')
        <p class="hint">Angka sebelum/sesudah, nilai buku, dan laba/rugi baru terisi saat Posting. Pakai Pratinjau di form ubah untuk melihat perkiraannya.</p>
    @endif
</div>

<div class="actions" style="margin-top:1rem; flex-wrap:wrap">
    @if ($can['update'])
        <a href="{{ route("web.fa-docs.{$doc}.edit", $d['id']) }}" class="btn">Ubah</a>
    @endif
    @if ($can['post'])
        <form method="POST" action="{{ route("web.fa-docs.{$doc}.post", $d['id']) }}" class="inline"
              onsubmit="return confirm('Posting dokumen ini? Nomor dan jurnal akan dibuat, dan dokumen tidak bisa diubah lagi.')">
            @csrf
            <button type="submit" class="btn btn-brand">Posting</button>
        </form>
    @endif
    @if ($can['delete'])
        <form method="POST" action="{{ route("web.fa-docs.{$doc}.destroy", $d['id']) }}" class="inline" onsubmit="return confirm('Hapus draft ini?')">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger">Hapus draft</button>
        </form>
    @endif
</div>

@if ($can['void'])
    <form method="POST" action="{{ route("web.fa-docs.{$doc}.void", $d['id']) }}" class="card" style="margin-top:1rem"
          onsubmit="return confirm('Batalkan (Void) dokumen ini? Jurnal pembalik akan dibuat.')">
        @csrf
        <x-form.input name="alasan" label="Alasan pembatalan (Void)" maxlength="400" />
        <div class="actions"><button type="submit" class="btn btn-danger">Void dokumen</button></div>
    </form>
@endif
@endsection
