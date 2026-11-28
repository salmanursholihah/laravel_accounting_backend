@extends('layouts.app')
@section('title', $s['judul'] . ' ' . ($d->nomor ?: '(Draft)'))
@section('content')
@php
    $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
    $qtyFmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
    $okStatus = ['posted', 'open', 'closed', 'berjalan', 'selesai', 'executed'];
    $dateKey = $s['date'];
    $fmt = function ($v, $e, $line = null) use ($lookups, $rp, $qtyFmt, $invoices) {
        $type = $e[2] ?? 'text';
        if ($v === null || $v === '') { return '—'; }
        return match ($type) {
            'date' => \Carbon\Carbon::parse($v)->format('d/m/Y'),
            'money' => $rp($v),
            'qty' => $qtyFmt($v),
            'bool' => $v ? 'Ya' : 'Belum',
            'lookup' => $lookups[$e[3]][(int) $v] ?? ('#' . $v),
            'invoice' => $invoices[(int) $v] ?? ('#' . $v),
            default => $v,
        };
    };
@endphp
<div class="head">
    <h2>{{ $s['judul'] }} {{ $d->nomor ?: '(belum bernomor)' }}</h2>
    <div>
        <x-ui.badge :tone="in_array($d->status, $okStatus, true) ? 'ok' : 'off'">{{ $s['statuses'][$d->status] ?? $d->status }}</x-ui.badge>
        <a href="{{ route("web.stockdoc.{$doc}.index") }}" class="btn btn-sm">Kembali ke daftar</a>
    </div>
</div>

<div class="card">
    <div class="grid2">
        <div class="field"><span class="label">{{ $s['date_label'] ?? 'Tanggal' }}</span><div>{{ \Carbon\Carbon::parse($d->{$dateKey})->format('d/m/Y') }}</div></div>
        @foreach ($s['show'] as $e)
            <div class="field"><span class="label">{{ $e[1] }}</span>
                <div>
                    @if (($e[2] ?? '') === 'ref')
                        @if ($refs[$e[0]] ?? null)<a href="{{ $refs[$e[0]]['url'] }}">{{ $refs[$e[0]]['nomor'] }}</a>@else — @endif
                    @else
                        {{ $fmt($d->{$e[0]} ?? null, $e) }}
                    @endif
                </div>
            </div>
        @endforeach
        @if ($d->status === 'void')
            <div class="field"><span class="label">Alasan void</span><div>{{ $d->alasan_void ?: '—' }}</div></div>
        @endif
        @if ($d->status === 'canceled')
            <div class="field"><span class="label">Alasan pembatalan</span><div>{{ $d->alasan_batal ?: '—' }}</div></div>
        @endif
    </div>
</div>

<x-table>
    <x-slot:head>
        <tr>
            <th>#</th>
            @foreach ($s['line_show'] as $e)<th class="{{ in_array($e[2] ?? 'text', ['qty', 'money'], true) ? 'r' : '' }}">{{ $e[1] }}</th>@endforeach
        </tr>
    </x-slot:head>
    @forelse ($lines as $l)
        <tr>
            <td>{{ $loop->iteration }}</td>
            @foreach ($s['line_show'] as $e)
                <td class="{{ in_array($e[2] ?? 'text', ['qty', 'money'], true) ? 'r' : '' }}">
                    @if (($e[2] ?? '') === 'invoice' && isset($invoices[(int) $l->{$e[0]}]))
                        <a href="{{ route('web.trade.purchase_invoice.show', (int) $l->{$e[0]}) }}">{{ $invoices[(int) $l->{$e[0]}] }}</a>
                    @else
                        {{ $fmt($l->{$e[0]} ?? null, $e) }}
                    @endif
                </td>
            @endforeach
        </tr>
    @empty
        <tr><td colspan="{{ count($s['line_show']) + 1 }}" class="empty">Tidak ada baris.</td></tr>
    @endforelse
</x-table>

<div class="actions" style="margin-top:1rem; flex-wrap:wrap">
    @if ($can['update'])
        <a href="{{ route("web.stockdoc.{$doc}.edit", $d->id) }}" class="btn">Ubah</a>
    @endif
    @if ($can['open'])
        <form method="POST" action="{{ route("web.stockdoc.{$doc}.open", $d->id) }}" class="inline"
              onsubmit="return confirm('Buka dokumen ini? Nomor akan diberikan dan dokumen tidak bisa diubah lagi.')">
            @csrf
            <button type="submit" class="btn btn-brand">Buka (Open)</button>
        </form>
    @endif
    @if ($can['execute'])
        <form method="POST" action="{{ route("web.stockdoc.{$doc}.execute", $d->id) }}" class="inline"
              onsubmit="return confirm('Eksekusi perintah ini? Draft Pembayaran Pembelian akan dibuat per pemasok.')">
            @csrf
            <button type="submit" class="btn btn-brand">Eksekusi (buat Draft Pembayaran)</button>
        </form>
    @endif
    @if ($can['post'])
        <form method="POST" action="{{ route("web.stockdoc.{$doc}.post", $d->id) }}" class="inline"
              onsubmit="return confirm('Posting dokumen ini? Nomor, mutasi stok, dan jurnal akan dibuat, dan dokumen tidak bisa diubah lagi.')">
            @csrf
            <button type="button" class="btn" data-preview-url="{{ route("web.stockdoc.{$doc}.preview-saved", $d->id) }}" data-preview-mode="get">Pratinjau Jurnal</button>
            <button type="submit" class="btn btn-brand">{{ app(\App\Services\Accounting\Approval\ApprovalService::class)->requirementFor($doc, $d, request()->user(), \App\Models\ApprovalRule::AKSI_POST) ? 'Ajukan Persetujuan' : 'Posting' }}</button>
        </form>
    @endif
    @if ($can['hasil'])
        <a href="{{ route('web.stockdoc.stock_opname_result.create', ['perintah' => $d->id]) }}" class="btn btn-brand">Isi Hasil Stok Opname</a>
    @endif
    @if ($can['close'])
        <form method="POST" action="{{ route("web.stockdoc.{$doc}.close", $d->id) }}" class="inline"
              onsubmit="return confirm('Tutup dokumen ini? Sisa yang belum dipenuhi tidak akan diproses lagi.')">
            @csrf
            <button type="submit" class="btn">Tutup</button>
        </form>
    @endif
    @if ($can['delete'])
        <form method="POST" action="{{ route("web.stockdoc.{$doc}.destroy", $d->id) }}" class="inline" onsubmit="return confirm('Hapus draft ini?')">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger">Hapus draft</button>
        </form>
    @endif
</div>

@if ($can['cancel'])
    <form method="POST" action="{{ route("web.stockdoc.{$doc}.cancel", $d->id) }}" class="card" style="margin-top:1rem"
          onsubmit="return confirm('Batalkan dokumen ini?')">
        @csrf
        @if ($s['flow'] !== 'order')
            <x-form.input name="alasan" label="Alasan pembatalan" maxlength="400" />
        @else
            <p class="hint" style="margin-bottom:.5rem">Perintah yang sudah punya Hasil Stok Opname aktif tidak bisa dibatalkan; hapus atau void hasilnya dulu.</p>
        @endif
        <div class="actions"><button type="submit" class="btn btn-danger">Batalkan {{ $s['flow'] === 'order' ? 'perintah' : 'dokumen' }}</button></div>
    </form>
@endif

@if ($can['void'])
    <form method="POST" action="{{ route("web.stockdoc.{$doc}.void", $d->id) }}" class="card" style="margin-top:1rem"
          onsubmit="return confirm('Batalkan (Void) dokumen ini? Jurnal pembalik dan koreksi stok akan dibuat.')">
        @csrf
        <x-form.input name="alasan" label="Alasan pembatalan (Void)" maxlength="400" />
        <div class="actions"><button type="submit" class="btn btn-danger">Void dokumen</button></div>
    </form>
@endif
{{-- batch3-preview --}}
@include('pages.partials._journal_preview_host')
@endsection
