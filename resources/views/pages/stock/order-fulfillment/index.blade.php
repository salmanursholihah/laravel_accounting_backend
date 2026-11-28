@extends('layouts.app')
@section('title', 'Pemenuhan Pesanan')
@section('content')
@php $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.') ?: '0'; @endphp
<div class="head"><h2>Pemenuhan Pesanan</h2></div>
<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.select name="warehouse_id" label="Gudang" :options="$warehouses" :value="$f['warehouse_id'] ?? null" placeholder="Semua gudang" />
        <x-form.input name="q" label="Cari pesanan, pelanggan, atau barang" :value="$f['q'] ?? null" maxlength="50" />
        <x-form.checkbox name="hanya_kurang" label="Hanya yang stoknya kurang" :checked="$onlyShort" />
    </div>
    <div class="actions"><button type="submit" class="btn btn-brand">Tampilkan</button><a href="{{ route('web.stock.fulfillment.index') }}" class="btn">Atur ulang</a></div>
</form>
<x-table>
    <x-slot:head>
        <tr><th>Pesanan</th><th>Pelanggan</th><th>Barang</th><th>Gudang</th><th class="r">Dipesan</th><th class="r">Terpenuhi</th><th class="r">Sisa</th><th class="r">Stok</th><th>Status stok</th></tr>
    </x-slot:head>
    @forelse ($rows as $r)
        @php $short = (float) $r->qty_stok < (float) $r->qty_sisa; @endphp
        <tr>
            <td>{{ $r->nomor ?? '—' }}<br><span class="hint">{{ \Illuminate\Support\Carbon::parse($r->tanggal)->format('d/m/Y') }}</span></td>
            <td>{{ $r->pelanggan ?? '—' }}</td>
            <td>{{ $r->kode }} - {{ $r->barang }}</td>
            <td>{{ $r->gudang ?? '—' }}</td>
            <td class="r">{{ $q($r->qty) }}</td>
            <td class="r">{{ $q($r->qty_terpenuhi) }}</td>
            <td class="r">{{ $q($r->qty_sisa) }}</td>
            <td class="r">{{ $q($r->qty_stok) }}</td>
            <td><x-ui.badge :tone="$short ? 'off' : 'ok'">{{ $short ? 'Kurang ' . $q((float) $r->qty_sisa - (float) $r->qty_stok) : 'Cukup' }}</x-ui.badge></td>
        </tr>
    @empty
        <tr><td colspan="9" class="empty">Tidak ada pesanan penjualan yang masih punya sisa.</td></tr>
    @endforelse
</x-table>
<p class="hint">Hanya baris barang pada pesanan berstatus Open atau Partial. Menampilkan maksimal 300 baris.</p>
@endsection
