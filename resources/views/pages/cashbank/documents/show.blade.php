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
        <a href="{{ route("web.docs.{$doc}.index") }}" class="btn btn-sm">Kembali ke daftar</a>
    </div>
</div>

<div class="card">
    <div class="grid2">
        <div class="field"><span class="label">Tanggal</span><div>{{ $d->tanggal->format('d/m/Y') }}</div></div>
        @if ($s['lines'])
            <div class="field"><span class="label">{{ $s['bank_label'] }}</span><div>{{ $d->{$s['bank_col']} ? ($banks[$d->{$s['bank_col']}] ?? '—') : '—' }}</div></div>
            <div class="field"><span class="label">Kontak</span><div>{{ $d->contact_id ? ($contacts[$d->contact_id] ?? '—') : '—' }}</div></div>
            <div class="field"><span class="label">Total</span><div><b>{{ $rp($d->total) }}</b></div></div>
            @if ($doc === 'expense')
                <div class="field"><span class="label">Cara pembayaran</span><div>{{ $d->jenis_pembayaran === 'utang' ? 'Utang usaha' : 'Kas/Bank' }}</div></div>
                <div class="field"><span class="label">No. faktur pajak</span><div>{{ $d->no_faktur_pajak ?: '—' }}</div></div>
            @endif
        @elseif ($doc === 'supplier_transfer')
            <div class="field"><span class="label">Pemasok</span><div>{{ $contacts[$d->contact_id] ?? '—' }}</div></div>
            <div class="field"><span class="label">Bayar dari rekening</span><div>{{ $banks[$d->bank_account_id] ?? '—' }}</div></div>
            <div class="field"><span class="label">Rekening tujuan pemasok</span><div>{{ $d->rekening_tujuan_pemasok ?: '—' }}</div></div>
            <div class="field"><span class="label">Nominal</span><div><b>{{ $rp($d->nominal) }}</b></div></div>
            <div class="field"><span class="label">Biaya admin</span><div>{{ $rp($d->biaya_admin ?? 0) }}</div></div>
        @else
            <div class="field"><span class="label">Dari rekening</span><div>{{ $banks[$d->rekening_asal_id] ?? '—' }}</div></div>
            <div class="field"><span class="label">Ke rekening</span><div>{{ $banks[$d->rekening_tujuan_id] ?? '—' }}</div></div>
            <div class="field"><span class="label">Nominal</span><div><b>{{ $rp($d->nominal) }}</b></div></div>
            <div class="field"><span class="label">Biaya admin</span><div>{{ $rp($d->biaya_admin ?? 0) }}</div></div>
        @endif
        <div class="field"><span class="label">Memo</span><div>{{ $d->memo ?: '—' }}</div></div>
        @if ($d->status === 'void')
            <div class="field"><span class="label">Alasan void</span><div>{{ $d->alasan_void ?: '—' }}</div></div>
        @endif
    </div>
</div>

@if ($s['lines'])
    <x-table>
        <x-slot:head>
            <tr><th>#</th><th>Akun</th><th>Deskripsi</th><th class="r">Nominal</th><th>Pajak</th></tr>
        </x-slot:head>
        @foreach ($d->lines as $l)
            <tr>
                <td>{{ $l->line_no }}</td>
                <td>{{ $accounts[$l->account_id] ?? ('#' . $l->account_id) }}</td>
                <td>{{ $l->deskripsi ?: '—' }}</td>
                <td class="r">{{ $rp($l->nominal) }}</td>
                <td>{{ $l->tax_code_id ? 'Kena pajak' : '—' }}</td>
            </tr>
        @endforeach
    </x-table>
@endif

<div class="actions" style="margin-top:1rem; flex-wrap:wrap">
    @if ($can['update'])
        <a href="{{ route("web.docs.{$doc}.edit", $d->id) }}" class="btn">Ubah</a>
    @endif
    @if ($can['post'])
        <form method="POST" action="{{ route("web.docs.{$doc}.post", $d->id) }}" class="inline"
              onsubmit="return confirm('Posting dokumen ini? Nomor dan jurnal akan dibuat, dan dokumen tidak bisa diubah lagi.')">
            @csrf
            <button type="submit" class="btn btn-brand">Posting</button>
        </form>
    @endif
    @if ($can['delete'])
        <form method="POST" action="{{ route("web.docs.{$doc}.destroy", $d->id) }}" class="inline" onsubmit="return confirm('Hapus draft ini?')">
            @csrf
            @method('DELETE')
            <button type="submit" class="btn btn-danger">Hapus draft</button>
        </form>
    @endif
</div>

@if ($can['void'])
    <form method="POST" action="{{ route("web.docs.{$doc}.void", $d->id) }}" class="card" style="margin-top:1rem"
          onsubmit="return confirm('Batalkan (Void) dokumen ini? Jurnal pembalik akan dibuat.')">
        @csrf
        <x-form.input name="alasan" label="Alasan pembatalan (Void)" maxlength="400" />
        <div class="actions"><button type="submit" class="btn btn-danger">Void dokumen</button></div>
    </form>
@endif
@endsection
