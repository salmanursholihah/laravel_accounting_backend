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
        <tr><th>Pesanan</th><th>Pelanggan</th><th>Barang</th><th>Gudang</th><th class="r">Dipesan</th><th class="r">Terpenuhi</th><th class="r">Sisa</th><th class="r">Stok</th><th class="r">Ditahan</th><th>Status stok</th><th>Tahan stok</th></tr>
    </x-slot:head>
    @forelse ($rows as $r)
        @php
            $short = (float) $r->qty_stok < (float) $r->qty_sisa;
            $tersedia = max((float) $r->qty_stok - ((float) $r->qty_ditahan_total - (float) $r->qty_ditahan), 0);
            $usul = min((float) $r->qty_sisa, $tersedia);
        @endphp
        <tr>
            <td>{{ $r->nomor ?? '—' }}<br><span class="hint">{{ \Illuminate\Support\Carbon::parse($r->tanggal)->format('d/m/Y') }}</span></td>
            <td>{{ $r->pelanggan ?? '—' }}</td>
            <td>{{ $r->kode }} - {{ $r->barang }}</td>
            <td>{{ $r->gudang ?? '—' }}</td>
            <td class="r">{{ $q($r->qty) }}</td>
            <td class="r">{{ $q($r->qty_terpenuhi) }}</td>
            <td class="r">{{ $q($r->qty_sisa) }}</td>
            <td class="r">{{ $q($r->qty_stok) }}</td>
            <td class="r">{{ $q($r->qty_ditahan) }}</td>
            <td><x-ui.badge :tone="$short ? 'off' : 'ok'">{{ $short ? 'Kurang ' . $q((float) $r->qty_sisa - (float) $r->qty_stok) : 'Cukup' }}</x-ui.badge></td>
            <td>
                @if ((float) $r->qty_ditahan > 0)
                    <form method="POST" action="{{ route('web.stock.fulfillment.release', $r->line_id) }}">@csrf @method('DELETE')<button type="submit" class="btn btn-sm">Lepas</button></form>
                @elseif ($usul > 0)
                    <form method="POST" action="{{ route('web.stock.fulfillment.reserve', $r->line_id) }}" style="display:flex;gap:.25rem">@csrf
                        <input type="text" name="qty" value="{{ $q($usul) }}" inputmode="decimal" style="width:6rem"><button type="submit" class="btn btn-sm">Tahan</button></form>
                @else
                    <span class="hint">Tidak ada stok tersedia</span>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="11" class="empty">Tidak ada pesanan penjualan yang masih punya sisa.</td></tr>
    @endforelse
</x-table>
<p class="hint">Hanya baris barang pada pesanan berstatus Open atau Partial. Menampilkan maksimal 300 baris. Stok yang ditahan tidak bisa dipakai transaksi lain (faktur langsung, pemindahan, penyesuaian); pengiriman pesanan yang menahannya boleh memakainya. Tahanan lepas otomatis saat pesanan dikirim penuh, ditutup, atau dibatalkan.</p>
@endsection
