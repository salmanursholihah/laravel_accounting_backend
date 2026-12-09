@extends('layouts.app')
@section('title', 'Langganan')
@section('content')
@php
    $paketSaatIni = $state['plan'];
    $sub = $state['subscription'];
    $mode = $state['mode'];
    $badge = ['pending' => 'Menunggu pembayaran', 'paid' => 'Lunas', 'expired' => 'Kedaluwarsa', 'canceled' => 'Dibatalkan', 'failed' => 'Ditolak'];
    $rp = fn ($n) => 'Rp ' . number_format((float) $n, 0, ',', '.');
@endphp

<div class="head"><h2>Langganan</h2></div>

<div class="card" style="margin-bottom:1rem">
    <h3>Paket saat ini</h3>
    @if ($mode === 'legacy')
        <p>Perusahaan ini belum memakai paket. Semua fitur aktif dan tanpa batas.</p>
    @else
        <p>
            <b>{{ $paketSaatIni?->nama ?? '—' }}</b>
            @if ($mode === 'fallback') <x-ui.badge tone="warn">Langganan berakhir, memakai paket bawaan</x-ui.badge>
            @elseif ($sub?->status === 'trial') <x-ui.badge tone="info">Trial</x-ui.badge>
            @else <x-ui.badge tone="ok">Aktif</x-ui.badge>
            @endif
        </p>
        @if ($sub)
            <p class="hint">Mulai {{ $sub->mulai_pada }} · {{ $sub->berakhir_pada ? 'berakhir ' . $sub->berakhir_pada : 'tanpa batas waktu' }}</p>
        @endif
    @endif
</div>

@if (! $online)
    <div class="alert alert-err" role="alert">Pembayaran langganan online belum diaktifkan oleh platform. Hubungi admin platform untuk mengganti atau memperpanjang paket.</div>
@endif

<h3>Pilih paket</h3>
@if (! $isOwner)
    <p class="hint">Hanya Owner perusahaan yang dapat memilih paket dan membayar.</p>
@endif
<x-table>
    <x-slot:head><tr><th>Paket</th><th>Harga</th><th>Masa aktif</th><th>Batas</th><th class="r">Aksi</th></tr></x-slot:head>
    @forelse ($plans as $p)
        <tr>
            <td><b>{{ $p->nama }}</b>@if ($p->deskripsi)<br><small>{{ $p->deskripsi }}</small>@endif</td>
            <td>{{ $rp($p->harga_bulanan) }}</td>
            <td>{{ $p->masa_aktif_hari ?: \App\Services\Platform\Billing\SubscriptionBilling::DURASI_BAWAAN }} hari</td>
            <td><small>
                Pengguna: {{ $p->max_users ?? '∞' }} · Perusahaan: {{ $p->max_companies ?? '∞' }}<br>
                Transaksi/bulan: {{ $p->max_tx_month ?? '∞' }} · Berkas: {{ $p->max_file_mb !== null ? $p->max_file_mb . ' MB' : '∞' }}
            </small></td>
            <td class="r">
                @if ($isOwner && $online)
                    <form method="POST" action="{{ route('web.subscription.checkout') }}" class="inline">@csrf
                        <input type="hidden" name="plan_id" value="{{ $p->id }}">
                        <button type="submit" class="btn btn-sm btn-brand">
                            {{ $paketSaatIni && $paketSaatIni->id == $p->id && $mode === 'plan' ? 'Perpanjang' : 'Pilih & bayar' }}
                        </button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="5" class="empty">Belum ada paket berbayar yang tersedia.</td></tr>
    @endforelse
</x-table>
<p class="hint">Satu pembayaran = satu masa aktif paket. Memperpanjang paket yang sama menambah masa aktif dari tanggal berakhir. Paket aktif langsung setelah pembayaran lunas.</p>

<h3>Tagihan</h3>
<x-table>
    <x-slot:head><tr><th>Tanggal</th><th>No. tagihan</th><th>Paket</th><th>Jumlah</th><th>Status</th><th class="r">Aksi</th></tr></x-slot:head>
    @forelse ($invoices as $i)
        <tr>
            <td>{{ $i->created_at }}</td>
            <td><code>{{ $i->order_id }}</code></td>
            <td>{{ $i->plan_nama }}</td>
            <td>{{ $rp($i->jumlah) }}</td>
            <td>
                <x-ui.badge :tone="$i->status === 'paid' ? 'ok' : ($i->status === 'pending' ? 'pending' : 'bad')">{{ $badge[$i->status] ?? $i->status }}</x-ui.badge>
                @if ($i->catatan)<br><small>{{ $i->catatan }}</small>@endif
            </td>
            <td class="r">
                @if ($i->status === 'pending')
                    @if ($i->payment_url)<a class="btn btn-sm" href="{{ $i->snap_token ? route('web.subscription.pay', $i->id) : $i->payment_url }}" rel="noopener">Bayar</a>@endif
                    <form method="POST" action="{{ route('web.subscription.sync', $i->id) }}" class="inline">@csrf
                        <button type="submit" class="btn btn-sm">Cek status</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty">Belum ada tagihan.</td></tr>
    @endforelse
</x-table>
@endsection
