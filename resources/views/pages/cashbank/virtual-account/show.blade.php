@extends('layouts.app')
@section('title', 'Tagihan ' . $t->order_id)
@section('content')
<div class="head">
    <h2>{{ $t->channel === 'qris' ? 'Tagihan QRIS' : 'Virtual Account ' . ($banks[$t->bank] ?? $t->bank) }}</h2>
    <a href="{{ route('web.cashbank.va.index') }}" class="btn">Kembali</a>
</div>
<div class="card">
    <p>Faktur <strong>{{ $t->faktur ?: '—' }}</strong> · Order <code>{{ $t->order_id }}</code></p>
    <p>Nominal <strong>Rp {{ number_format((float) $t->nominal, 0, ',', '.') }}</strong> · Status <x-ui.badge :tone="$t->status === 'paid' ? 'ok' : 'off'">{{ $statusLabels[$t->status] ?? $t->status }}</x-ui.badge></p>
    @if ($t->kadaluarsa_pada)
        <p>Berlaku sampai {{ \Carbon\Carbon::parse($t->kadaluarsa_pada)->format('d/m/Y H:i') }}</p>
    @endif
    @if ($t->channel === 'va')
        <p>Nomor VA:</p>
        <p style="font-size:1.6rem;font-weight:700;letter-spacing:.05em">{{ $t->va_number }}</p>
    @else
        @if ($t->qr_url)
            <img src="{{ $t->qr_url }}" alt="Kode QRIS" style="max-width:260px">
        @endif
        @if ($t->qr_string)
            <p class="hint">Teks QR: <code style="word-break:break-all">{{ $t->qr_string }}</code></p>
        @endif
    @endif
    @if ($t->error)
        <div class="alert alert-err">{{ $t->error }}</div>
    @endif
</div>
@endsection
