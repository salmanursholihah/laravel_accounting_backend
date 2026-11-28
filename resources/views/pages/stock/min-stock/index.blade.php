@extends('layouts.app')
@section('title', 'Barang Stok Minimum')
@section('content')
@php $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.') ?: '0'; @endphp
<div class="head">
    <h2>Barang Stok Minimum</h2>
    <div>
        @if ($below)
            <a href="{{ route('web.stock.min-stock.index') }}" class="btn btn-sm">Tampilkan semua yang punya minimum</a>
        @else
            <a href="{{ route('web.stock.min-stock.index', ['di_bawah' => 1]) }}" class="btn btn-sm">Hanya yang di bawah minimum</a>
        @endif
    </div>
</div>

<x-table>
    <x-slot:head>
        <tr><th>Barang</th><th>Gudang</th><th class="r">Saldo</th><th class="r">Minimum</th><th>Status</th>@if ($canUpdate)<th class="r">Ubah minimum</th>@endif</tr>
    </x-slot:head>
    @forelse ($rows as $r)
        @php $low = (float) $r->qty_saldo <= (float) $r->stok_minimum; @endphp
        <tr>
            <td>{{ $r->kode }} - {{ $r->nama }}</td>
            <td>{{ $r->gudang }}</td>
            <td class="r">{{ $q($r->qty_saldo) }}</td>
            <td class="r">{{ $q($r->stok_minimum) }}</td>
            <td><x-ui.badge :tone="$low ? 'off' : 'ok'">{{ $low ? 'Menipis' : 'Aman' }}</x-ui.badge></td>
            @if ($canUpdate)
                <td class="r">
                    <form method="POST" action="{{ route('web.stock.min-stock.set') }}" class="inline">
                        @csrf
                        <input type="hidden" name="item_id" value="{{ $r->item_id }}">
                        <input type="hidden" name="warehouse_id" value="{{ $r->warehouse_id }}">
                        <input type="text" name="stok_minimum" value="{{ $q($r->stok_minimum) }}" inputmode="decimal" style="width:6rem;text-align:right">
                        <button type="submit" class="btn btn-sm">Simpan</button>
                    </form>
                </td>
            @endif
        </tr>
    @empty
        <tr><td colspan="6" class="empty">{{ $below ? 'Tidak ada barang di bawah minimum.' : 'Belum ada barang dengan stok minimum.' }}</td></tr>
    @endforelse
</x-table>

@if ($canUpdate)
    <form method="POST" action="{{ route('web.stock.min-stock.set') }}" class="card" style="margin-top:1rem">
        @csrf
        <h3 style="margin-bottom:.5rem">Atur minimum baru</h3>
        @include('pages.partials._form_errors')
        <div class="grid2">
            <x-form.select name="item_id" label="Barang" :options="$items" :value="old('item_id')" placeholder="— Pilih barang —" />
            <x-form.select name="warehouse_id" label="Gudang" :options="$warehouses" :value="old('warehouse_id')" placeholder="— Pilih gudang —" />
            <x-form.input name="stok_minimum" label="Stok minimum" :value="old('stok_minimum')" inputmode="decimal" hint="Isi 0 untuk menghapus minimum." />
        </div>
        <div class="actions"><button type="submit" class="btn btn-brand">Simpan minimum</button></div>
    </form>
@endif
@endsection
