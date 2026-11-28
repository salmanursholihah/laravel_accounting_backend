@extends('layouts.app')
@section('title', 'Harga Pemasok')
@section('content')
@php $rp = fn ($v) => number_format((float) $v, 2, ',', '.'); @endphp
<div class="head">
    <h2>Harga Pemasok</h2>
    @if ($can['create'])
        <a href="{{ route('web.purchasing.supplier-prices.create') }}" class="btn btn-brand">+ Tambah harga</a>
    @endif
</div>

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.select name="contact_id" label="Pemasok" :options="$suppliers" :value="$filter['contact_id'] ?? null" placeholder="Semua pemasok" />
        <x-form.select name="item_id" label="Barang" :options="$items" :value="$filter['item_id'] ?? null" placeholder="Semua barang" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button><a href="{{ route('web.purchasing.supplier-prices.index') }}" class="btn">Atur ulang</a></div>
</form>

<x-table>
    <x-slot:head>
        <tr><th>Pemasok</th><th>Barang</th><th class="r">Harga beli</th><th>Berlaku dari</th><th>Berlaku sampai</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $r)
        <tr>
            <td>{{ $suppliers[$r->contact_id] ?? '—' }}</td>
            <td>{{ $items[$r->item_id] ?? '—' }}</td>
            <td class="r">{{ $rp($r->harga_beli) }}</td>
            <td>{{ $r->berlaku_dari->format('d/m/Y') }}</td>
            <td>{{ $r->berlaku_sampai ? $r->berlaku_sampai->format('d/m/Y') : '—' }}</td>
            <td class="r">
                @if ($can['update'])<a href="{{ route('web.purchasing.supplier-prices.edit', $r->id) }}" class="btn btn-sm">Ubah</a>@endif
                @if ($can['delete'])
                    <form method="POST" action="{{ route('web.purchasing.supplier-prices.destroy', $r->id) }}" class="inline" onsubmit="return confirm('Hapus harga ini?')">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty">Belum ada harga pemasok.</td></tr>
    @endforelse
</x-table>
@endsection
