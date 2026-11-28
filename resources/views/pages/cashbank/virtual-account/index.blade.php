@extends('layouts.app')
@section('title', 'SmartLink Virtual Account')
@section('content')
<div class="head">
    <h2>Virtual Account &amp; QRIS (Midtrans)</h2>
    @if ($can['create'])
        <a href="{{ route('web.cashbank.va.create') }}" class="btn btn-brand">+ Buat tagihan</a>
    @endif
</div>
<p class="hint">Kunci Midtrans diatur di halaman SmartLink e-Payment. Pembayaran lunas otomatis menjadi Penerimaan Penjualan.</p>

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.select name="channel" label="Jenis" :options="$channels" :value="$filters['channel'] ?? null" placeholder="Semua" />
        <x-form.select name="status" label="Status" :options="$statusLabels" :value="$filters['status'] ?? null" placeholder="Semua" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button></div>
</form>

<x-table>
    <x-slot:head>
        <tr><th>Order</th><th>Faktur / Pelanggan</th><th>Jenis</th><th>Nomor VA</th><th class="r">Nominal</th><th>Status</th><th>Berlaku sampai</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $t)
        <tr>
            <td>{{ $t->order_id }}<span class="hint">{{ \Carbon\Carbon::parse($t->created_at)->format('d/m/Y H:i') }}</span></td>
            <td>{{ $t->faktur ?: '—' }}<span class="hint">{{ $t->pelanggan ?: '' }}</span></td>
            <td>{{ $t->channel === 'qris' ? 'QRIS' : 'VA ' . ($banks[$t->bank] ?? $t->bank) }}</td>
            <td>{{ $t->va_number ?: '—' }}</td>
            <td class="r">{{ number_format((float) $t->nominal, 2, ',', '.') }}</td>
            <td><x-ui.badge :tone="$t->status === 'paid' ? 'ok' : 'off'">{{ $statusLabels[$t->status] ?? $t->status }}</x-ui.badge></td>
            <td>{{ $t->kadaluarsa_pada ? \Carbon\Carbon::parse($t->kadaluarsa_pada)->format('d/m/Y H:i') : '—' }}</td>
            <td class="r">
                <a href="{{ route('web.cashbank.va.show', $t->id) }}" class="btn btn-sm">Lihat</a>
                @if ($canSync && in_array($t->status, ['pending', 'perlu_tinjauan'], true))
                    <form method="POST" action="{{ route('web.cashbank.va.sync', $t->id) }}" class="inline">
                        @csrf
                        <button type="submit" class="btn btn-sm">Sinkron</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="8" class="empty">Belum ada tagihan VA atau QRIS.</td></tr>
    @endforelse
</x-table>
@endsection
