@extends('layouts.app')
@section('title', 'Barang per Gudang')
@section('content')
@php
    $q = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, '.', ''), '0'), '.') ?: '0';
    $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
@endphp
<div class="head"><h2>Barang per Gudang</h2></div>
<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.select name="warehouse_id" label="Gudang" :options="$warehouses" :value="$f['warehouse_id'] ?? null" placeholder="Semua gudang" />
        <x-form.input name="q" label="Cari kode / nama barang" :value="$f['q'] ?? null" maxlength="50" />
        <x-form.checkbox name="hanya_ada_stok" label="Hanya yang ada stok" :checked="$onlyStock" />
    </div>
    <div class="actions"><button type="submit" class="btn btn-brand">Tampilkan</button><a href="{{ route('web.reports.stock-per-warehouse') }}" class="btn">Atur ulang</a></div>
</form>
<x-table>
    <x-slot:head>
        <tr><th>Barang</th><th>Gudang</th><th class="r">Saldo</th><th class="r">Minimum</th>@if ($withCost)<th class="r">HPP rata-rata</th><th class="r">Nilai</th>@endif<th>Catatan</th></tr>
    </x-slot:head>
    @forelse ($data['rows'] as $r)
        <tr>
            <td>{{ $r['kode_barang'] }} - {{ $r['nama_barang'] }}</td>
            <td>{{ $r['nama_gudang'] }}</td>
            <td class="r">{{ $q($r['qty_saldo']) }}</td>
            <td class="r">{{ (float) $r['stok_minimum'] ? $q($r['stok_minimum']) : '—' }}</td>
            @if ($withCost)<td class="r">{{ $rp($r['hpp_rata_rata']) }}</td><td class="r">{{ $rp($r['nilai_saldo']) }}</td>@endif
            <td>{{ $r['perlu_hitung_ulang'] ? 'Perlu hitung ulang' : '' }}</td>
        </tr>
    @empty
        <tr><td colspan="{{ $withCost ? 7 : 5 }}" class="empty">Tidak ada data.</td></tr>
    @endforelse
</x-table>
@if ($data['next'])
    <div class="actions" style="margin-top:1rem"><a class="btn btn-sm" href="{{ request()->fullUrlWithQuery($data['next']) }}">Berikutnya &raquo;</a></div>
@endif
@unless ($withCost)<p class="hint">HPP dan nilai persediaan hanya tampil bagi pengguna dengan hak khusus lihat HPP.</p>@endunless
@endsection
