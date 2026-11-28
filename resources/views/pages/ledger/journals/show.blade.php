@extends('layouts.app')
@section('title', 'Jurnal ' . $j->nomor)
@section('content')
@php
    $tipeLabel = ['general' => 'Umum', 'correction' => 'Koreksi', 'auto' => 'Otomatis (dokumen)', 'reversal' => 'Pembalik'];
    $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
@endphp
<div class="head">
    <h2>Jurnal {{ $j->nomor }}</h2>
    <div>
        @if ($j->tipe === 'reversal')
            <x-ui.badge tone="off">Pembalik</x-ui.badge>
        @elseif ($j->dibalik_oleh_id)
            <x-ui.badge tone="off">Void</x-ui.badge>
        @else
            <x-ui.badge tone="ok">Posted</x-ui.badge>
        @endif
        <a href="{{ route('web.ledger.journals.index') }}" class="btn btn-sm">Kembali ke daftar</a>
    </div>
</div>

<div class="card">
    <div class="grid2">
        <div class="field"><span class="label">Tanggal</span><div>{{ $j->tanggal->format('d/m/Y') }}</div></div>
        <div class="field"><span class="label">Jenis</span><div>{{ $tipeLabel[$j->tipe] ?? $j->tipe }}</div></div>
        <div class="field"><span class="label">Memo</span><div>{{ $j->memo ?: '—' }}</div></div>
        @if ($j->dibalik_oleh_nomor)
            <div class="field"><span class="label">Dibalik oleh</span><div>{{ $j->dibalik_oleh_nomor }}</div></div>
        @endif
        @if ($asal)
            <div class="field"><span class="label">Membalik jurnal</span><div>{{ $asal }}</div></div>
        @endif
    </div>
</div>

<x-table>
    <x-slot:head>
        <tr><th>#</th><th>Akun</th><th>Memo</th><th>Kontak</th><th class="r">Debit</th><th class="r">Kredit</th></tr>
    </x-slot:head>
    @foreach ($lines as $l)
        <tr>
            <td>{{ $l->line_no }}</td>
            <td><b>{{ $l->kode }}</b> {{ $l->nama }}</td>
            <td>{{ $l->memo ?: '—' }}</td>
            <td>{{ $l->contact_id ? ($contacts[$l->contact_id] ?? '—') : '—' }}</td>
            <td class="r">{{ (float) $l->debit > 0 ? $rp($l->debit) : '' }}</td>
            <td class="r">{{ (float) $l->kredit > 0 ? $rp($l->kredit) : '' }}</td>
        </tr>
    @endforeach
    <tr><td colspan="4" class="r"><b>Total</b></td><td class="r"><b>{{ $rp($j->total_debit) }}</b></td><td class="r"><b>{{ $rp($j->total_kredit) }}</b></td></tr>
</x-table>

@if ($j->tipe === 'auto')
    <p class="hint" style="margin-top:1rem">Jurnal ini dibuat otomatis oleh dokumen sumbernya. Untuk membatalkan, Void dokumen sumbernya, bukan jurnalnya.</p>
@endif

@if ($canVoid)
    <form method="POST" action="{{ route('web.ledger.journals.void', $j->id) }}" class="card" style="margin-top:1rem"
          onsubmit="return confirm('Batalkan (Void) jurnal ini? Jurnal pembalik akan dibuat.')">
        @csrf
        <x-form.input name="alasan" label="Alasan pembatalan (Void)" maxlength="400" />
        <div class="actions"><button type="submit" class="btn btn-danger">Void jurnal</button></div>
    </form>
@endif
@endsection
