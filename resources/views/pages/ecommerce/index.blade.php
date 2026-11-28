@extends('layouts.app')
@section('title', 'SmartLink e-Commerce')
@section('content')
<div class="head">
    <h2>e-Commerce (toko online sendiri)</h2>
    <div>
        @if ($can['create'])
            <a href="{{ route('web.sales.ecommerce.import') }}" class="btn">Impor CSV</a>
            <a href="{{ route('web.sales.ecommerce.create') }}" class="btn btn-brand">+ Koneksi toko</a>
        @endif
    </div>
</div>

@if ($newKey)
    <div class="alert alert-ok">
        <strong>Kunci API (tampil sekali):</strong><br>
        <code style="word-break:break-all;font-size:1rem">{{ $newKey }}</code>
        <p class="hint">Simpan di pengaturan server toko online Anda. Kirim di header <code>X-Store-Key</code>.</p>
    </div>
@endif

<div class="card" style="margin-bottom:1rem">
    <p>Endpoint pesanan: <code>POST {{ $apiUrl }}</code> (JSON, header <code>X-Store-Key</code>). Contoh badan:</p>
    <pre style="overflow:auto">{"order_id":"TO-1001","tanggal":"2026-11-27","pembeli":"Budi","telepon":"0812","items":[{"kode":"BRS-5","qty":"2","harga":"65000"}]}</pre>
    <p class="hint">Setiap pesanan menjadi Pesanan Penjualan atas pelanggan bawaan koneksi. Kode barang harus sama dengan kode di Barang &amp; Jasa. Kirim ulang order_id yang sama aman (tidak membuat ganda).</p>
</div>

<x-table>
    <x-slot:head><tr><th>Toko</th><th>Kode</th><th>Pelanggan bawaan</th><th>Kunci</th><th>Status</th><th class="r">Aksi</th></tr></x-slot:head>
    @forelse ($conns as $c)
        <tr>
            <td>{{ $c->nama }}</td>
            <td>{{ $c->toko_id }}</td>
            <td>{{ $c->pelanggan ?: '—' }}</td>
            <td>{{ $c->token_hint ? '••••' . $c->token_hint : '—' }}</td>
            <td><x-ui.badge :tone="$c->status === 'aktif' ? 'ok' : 'off'">{{ $c->status === 'aktif' ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
            <td class="r">
                @if ($can['update'])
                    <form method="POST" action="{{ route('web.sales.ecommerce.rotate', $c->id) }}" class="inline" onsubmit="return confirm('Terbitkan kunci baru? Kunci lama langsung tidak berlaku.')">@csrf<button class="btn btn-sm">Kunci baru</button></form>
                    <form method="POST" action="{{ route('web.sales.ecommerce.toggle', $c->id) }}" class="inline">@csrf<button class="btn btn-sm">{{ $c->status === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' }}</button></form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty">Belum ada koneksi toko.</td></tr>
    @endforelse
</x-table>

<h3 style="margin:1.25rem 0 .5rem">Pesanan masuk</h3>
<x-table>
    <x-slot:head><tr><th>Waktu</th><th>Toko</th><th>No. pesanan toko</th><th>Pesanan Penjualan</th><th>Status</th><th class="r">Total</th></tr></x-slot:head>
    @forelse ($orders as $o)
        <tr>
            <td>{{ \Carbon\Carbon::parse($o->created_at)->format('d/m/Y H:i') }}</td>
            <td>{{ $o->toko ?: $o->toko_id }}</td>
            <td>{{ $o->platform_order_id }}</td>
            <td>{{ $o->nomor_so ?: '(draft)' }}</td>
            <td><x-ui.badge :tone="$o->status === 'open' ? 'ok' : 'off'">{{ $o->status }}</x-ui.badge></td>
            <td class="r">{{ $o->total !== null ? number_format((float) $o->total, 2, ',', '.') : '—' }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty">Belum ada pesanan masuk.</td></tr>
    @endforelse
</x-table>
@endsection
