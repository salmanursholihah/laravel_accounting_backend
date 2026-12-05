@extends('layouts.app')
@section('title', $s['judul'] . ' ' . ($d->nomor ?: '(Draft)'))
@section('content')
@php
    $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
    $qtyFmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',');
    $okStatus = ['posted', 'open', 'partial', 'closed'];
    $partnerLabel = $s['side'] === 'sales' ? 'Pelanggan' : 'Pemasok';
    $koreksi = ['kurangi_piutang' => 'Kurangi piutang', 'kredit_pelanggan' => 'Jadikan kredit pelanggan'];
    $bayar = ['belum' => 'Belum dibayar', 'sebagian' => 'Sebagian', 'lunas' => 'Lunas', 'sudah' => 'Sudah'];
@endphp
<div class="head">
    <h2>{{ $s['judul'] }} {{ $d->nomor ?: '(belum bernomor)' }}</h2>
    <div>
        <x-ui.badge :tone="in_array($d->status, $okStatus, true) ? 'ok' : 'off'">{{ $statuses[$d->status] ?? $d->status }}</x-ui.badge>
        <a href="{{ route("web.trade.{$doc}.index") }}" class="btn btn-sm">Kembali ke daftar</a>
    </div>
</div>

@foreach ($warnings as $w)
    <div class="alert alert-err">{{ $w['pesan'] ?? '' }}</div>
@endforeach

<div class="card">
    <div class="grid2">
        <div class="field"><span class="label">Tanggal</span><div>{{ \Carbon\Carbon::parse($d->tanggal)->format('d/m/Y') }}</div></div>
        <div class="field"><span class="label">{{ $partnerLabel }}</span><div>{{ $d->contact_id ? ($contacts[$d->contact_id] ?? '—') : '—' }}</div></div>
        @if ($sourceDoc)
            <div class="field"><span class="label">{{ $sourceDoc['label'] }}</span>
                <div><a href="{{ route("web.trade.{$sourceDoc['doc']}.show", $sourceDoc['id']) }}">{{ $sourceDoc['nomor'] }}</a></div></div>
        @endif
        @foreach ($s['show_extra'] as [$col, $label, $type])
            @php
                $v = $d->{$col} ?? null;
                if ($v === null || $v === '') { $text = '—'; }
                elseif ($type === 'date') { $text = \Carbon\Carbon::parse($v)->format('d/m/Y'); }
                elseif (str_starts_with($type, 'ref:')) { $text = ($refs[substr($type, 4)] ?? [])[(int) $v] ?? '#' . $v; }
                elseif ($type === 'money') { $text = $rp($v); }
                elseif ($type === 'koreksi') { $text = $koreksi[$v] ?? $v; }
                elseif ($col === 'status_pembayaran' || $col === 'status_faktur') { $text = $bayar[$v] ?? $v; }
                else { $text = $v; }
            @endphp
            <div class="field"><span class="label">{{ $label }}</span><div>{{ $text }}</div></div>
        @endforeach
        <div class="field"><span class="label">Memo</span><div>{{ $d->memo ?: '—' }}</div></div>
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
        <tr><th>#</th><th>Barang/Akun</th><th>Deskripsi</th><th class="r">Qty</th><th class="r">Harga</th><th class="r">Diskon %</th><th>Pajak</th><th class="r">Jumlah</th></tr>
    </x-slot:head>
    @foreach ($d->lines as $l)
        <tr>
            <td>{{ $l->line_no }}</td>
            <td>{{ $l->item_id ? ($items[$l->item_id] ?? ('#' . $l->item_id)) : ($l->account_id ? ($accounts[$l->account_id] ?? ('#' . $l->account_id)) : '—') }}</td>
            <td>{{ $l->deskripsi ?: '—' }}</td>
            <td class="r">{{ $qtyFmt($l->qty) }}</td>
            <td class="r">{{ $rp($l->harga) }}</td>
            <td class="r">{{ (float) $l->diskon_persen > 0 ? $qtyFmt($l->diskon_persen) : '—' }}</td>
            <td>{{ $l->tax_code_id ? ($taxes[$l->tax_code_id] ?? 'Kena pajak') : '—' }}</td>
            <td class="r">{{ $rp($l->jumlah) }}</td>
        </tr>
    @endforeach
</x-table>

@if ($s['totals'])
    <div class="card" style="margin-top:1rem; max-width:24rem; margin-left:auto">
        <div class="field"><span class="label">Subtotal</span><div class="r">{{ $rp($d->subtotal) }}</div></div>
        <div class="field"><span class="label">Diskon header</span><div class="r">{{ $rp($d->diskon) }}</div></div>
        <div class="field"><span class="label">DPP</span><div class="r">{{ $rp($d->dpp) }}</div></div>
        <div class="field"><span class="label">Pajak</span><div class="r">{{ $rp($d->total_pajak) }}</div></div>
        <div class="field"><span class="label">Total</span><div class="r"><b>{{ $rp($d->total) }}</b></div></div>
    </div>
@endif

<div class="actions" style="margin-top:1rem; flex-wrap:wrap">
    @if ($can['update'])
        <a href="{{ route("web.trade.{$doc}.edit", $d->id) }}" class="btn">Ubah</a>
    @endif
    @if ($can['open'])
        <form method="POST" action="{{ route("web.trade.{$doc}.open", $d->id) }}" class="inline"
              onsubmit="return confirm('Buka dokumen ini? Nomor akan diberikan dan dokumen tidak bisa diubah lagi.')">
            @csrf
            <button type="submit" class="btn btn-brand">Buka (Open)</button>
        </form>
    @endif
    @if ($can['post'])
        <form method="POST" action="{{ route("web.trade.{$doc}.post", $d->id) }}" class="inline"
              onsubmit="return confirm('Posting dokumen ini? Nomor, stok, dan jurnal akan dibuat, dan dokumen tidak bisa diubah lagi.')">
            @csrf
            <button type="button" class="btn" data-preview-url="{{ route("web.trade.{$doc}.preview-saved", $d->id) }}" data-preview-mode="get">Pratinjau Jurnal</button>
            <button type="submit" class="btn btn-brand">{{ app(\App\Services\Accounting\Approval\ApprovalService::class)->requirementFor($doc, $d, request()->user(), \App\Models\ApprovalRule::AKSI_POST) ? 'Ajukan Persetujuan' : 'Posting' }}</button>
        </form>
    @endif
    @if ($can['to_order'])
        <form method="POST" action="{{ route("web.trade.{$doc}.to-order", $d->id) }}" class="inline"
              onsubmit="return confirm('Buat Pesanan Penjualan (draft) dari penawaran ini?')">
            @csrf
            <button type="submit" class="btn btn-brand">Jadikan Pesanan</button>
        </form>
    @endif
    @if ($can['close'])
        <form method="POST" action="{{ route("web.trade.{$doc}.close", $d->id) }}" class="inline"
              onsubmit="return confirm('Tutup dokumen ini? Sisa yang belum dipenuhi tidak akan diproses lagi.')">
            @csrf
            <button type="submit" class="btn">Tutup</button>
        </form>
    @endif
    @if ($can['delete'])
        <form method="POST" action="{{ route("web.trade.{$doc}.destroy", $d->id) }}" class="inline" onsubmit="return confirm('Hapus draft ini?')">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger">Hapus draft</button>
        </form>
    @endif
</div>

@if ($can['cancel'])
    <form method="POST" action="{{ route("web.trade.{$doc}.cancel", $d->id) }}" class="card" style="margin-top:1rem"
          onsubmit="return confirm('Batalkan dokumen ini?')">
        @csrf
        <x-form.input name="alasan" label="Alasan pembatalan" maxlength="400" />
        <div class="actions"><button type="submit" class="btn btn-danger">Batalkan dokumen</button></div>
    </form>
@endif

@if ($can['void'])
    <form method="POST" action="{{ route("web.trade.{$doc}.void", $d->id) }}" class="card" style="margin-top:1rem"
          onsubmit="return confirm('Batalkan (Void) dokumen ini? Jurnal pembalik dan koreksi stok akan dibuat.')">
        @csrf
        <x-form.input name="alasan" label="Alasan pembatalan (Void)" maxlength="400" />
        <div class="actions"><button type="submit" class="btn btn-danger">Void dokumen</button></div>
    </form>
@endif
{{-- batch3-preview --}}
@include('pages.partials._journal_preview_host')
@endsection
