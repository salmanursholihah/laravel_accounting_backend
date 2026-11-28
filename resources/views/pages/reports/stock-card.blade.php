@extends('layouts.app')
@section('title', 'Kartu Stok')
@section('content')
@include('pages.reports._style')
@php
    $q = fn ($v) => \App\Support\Web\Fmt::qty($v);
    $rp = fn ($v) => \App\Support\Web\Fmt::rp($v);
    $sumber = [
        'sales_invoice' => 'Faktur Penjualan', 'purchase_invoice' => 'Faktur Pembelian', 'sales_delivery' => 'Pengiriman Pesanan',
        'goods_receipt' => 'Penerimaan Barang', 'sales_return' => 'Retur Penjualan', 'purchase_return' => 'Retur Pembelian',
        'stock_transfer' => 'Pemindahan Barang', 'stock_adjustment' => 'Penyesuaian Persediaan', 'work_order' => 'Pekerjaan Pesanan',
        'work_order_addition' => 'Penambahan Bahan Baku', 'opening_balance' => 'Saldo Awal', 'stock_recalc' => 'Hitung Ulang HPP',
    ];
@endphp
<div class="head"><h2>Kartu Stok</h2><div class="actions no-print"><button type="button" class="btn btn-sm" onclick="window.print()">Cetak</button></div></div>
<form method="GET" class="card no-print" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.select name="item_id" label="Barang" :options="$items" :value="$f['item_id'] ?? null" placeholder="- Pilih barang -" />
        <x-form.select name="warehouse_id" label="Gudang" :options="$warehouses" :value="$f['warehouse_id'] ?? null" placeholder="- Pilih gudang -" />
        <x-form.input name="dari" label="Dari tanggal" type="date" :value="$f['dari']" />
        <x-form.input name="sampai" label="Sampai tanggal" type="date" :value="$f['sampai']" />
    </div>
    <div class="actions"><button type="submit" class="btn btn-brand">Tampilkan</button></div>
</form>
@if (! $data)
    <div class="card">
        <p class="empty">Pilih barang dan gudang, lalu tekan Tampilkan.</p>
        @if ($items === [] || $warehouses === [])
            <div class="actions" style="justify-content:center"><a class="btn btn-brand" href="{{ $items === [] ? route('web.stock.items.index') : route('web.stock.warehouses.index') }}">{{ $items === [] ? 'Buka Barang & Jasa' : 'Buka Gudang' }}</a></div>
        @endif
    </div>
@else
    <div class="rpt-print-title"><b>{{ $activeCompany->nama ?? '' }}</b><br>Kartu Stok {{ $items[$f['item_id']] ?? '' }} - {{ $warehouses[$f['warehouse_id']] ?? '' }}<br>{{ \App\Support\Web\Fmt::tgl($f['dari']) }} s.d. {{ \App\Support\Web\Fmt::tgl($f['sampai']) }}</div>
    @if ($data['perlu_hitung_ulang'])
        <div class="alert alert-err">&#9888; Barang ini menunggu hitung ulang HPP karena ada transaksi bertanggal mundur. Nilai di bawah bisa berubah setelah hitung ulang selesai.</div>
    @endif
    <div class="card" style="margin-bottom:1rem">
        <div class="grid2">
            <div class="field"><span class="label">Barang</span><div><b>{{ $items[$f['item_id']] ?? '-' }}</b></div></div>
            <div class="field"><span class="label">Gudang</span><div><b>{{ $warehouses[$f['warehouse_id']] ?? '-' }}</b></div></div>
            <div class="field"><span class="label">Saldo awal (qty)</span><div>{{ $q($data['saldo_awal']['qty']) }}</div></div>
            @if ($withCost)<div class="field"><span class="label">Nilai saldo awal</span><div>{{ $rp($data['saldo_awal']['nilai']) }}</div></div>@endif
        </div>
    </div>
    <div class="rpt">
        <x-table>
            <x-slot:head><tr><th>Tanggal</th><th>Sumber</th><th class="r">Masuk</th><th class="r">Keluar</th><th class="r">Saldo Qty</th>@if ($withCost)<th class="r">HPP/unit</th><th class="r">Nilai</th><th class="r">Nilai Saldo</th>@endif</tr></x-slot:head>
            @forelse ($data['rows'] as $r)
                <tr>
                    <td>{{ \App\Support\Web\Fmt::tgl($r['tanggal']) }}</td>
                    <td>{{ $sumber[$r['source_type']] ?? ucfirst(str_replace('_', ' ', (string) $r['source_type'])) }} #{{ $r['source_id'] }}@if ($r['pembalik']) <span class="badge badge-off">&#8634; Pembalik (void)</span>@endif</td>
                    <td class="r">{{ (float) $r['qty_masuk'] != 0 ? $q($r['qty_masuk']) : '' }}</td>
                    <td class="r">{{ (float) $r['qty_keluar'] != 0 ? $q($r['qty_keluar']) : '' }}</td>
                    <td class="r"><b>{{ $q($r['qty_saldo']) }}</b></td>
                    @if ($withCost)
                        <td class="r">{{ $rp($r['harga_satuan']) }}</td>
                        <td class="r">{{ $rp($r['nilai']) }}</td>
                        <td class="r">{{ $rp($r['nilai_saldo']) }}</td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $withCost ? 8 : 5 }}" class="empty">Tidak ada mutasi stok pada rentang tanggal ini.</td></tr>
            @endforelse
        </x-table>
    </div>
    @if ($data['next_after_id'])
        <div class="actions no-print" style="margin-top:1rem"><a class="btn btn-sm" href="{{ request()->fullUrlWithQuery(['after_id' => $data['next_after_id']]) }}">Berikutnya &raquo;</a></div>
    @endif
    @if (! $withCost)<p class="rpt-note">Kolom HPP dan nilai hanya tampil untuk pengguna dengan hak khusus lihat HPP.</p>@endif
@endif
@endsection
