@extends('layouts.app')
@section('title', $row ? 'Ubah harga pemasok' : 'Tambah harga pemasok')
@section('content')
<form method="POST" class="card" action="{{ $row ? route('web.purchasing.supplier-prices.update', $row->id) : route('web.purchasing.supplier-prices.store') }}">
    @csrf
    @if ($row) @method('PUT') @endif
    @include('pages.partials._form_errors')
    <div class="grid2">
        @if ($row)
            <div class="field"><span class="label">Pemasok</span><div>{{ $supplierName }}</div></div>
            <div class="field"><span class="label">Barang</span><div>{{ $itemName }}</div></div>
        @else
            <x-form.select name="contact_id" label="Pemasok" :options="$suppliers" :value="old('contact_id')" placeholder="— Pilih pemasok —" />
            <x-form.select name="item_id" label="Barang" :options="$items" :value="old('item_id')" placeholder="— Pilih barang —" />
        @endif
        <x-form.input name="harga_beli" label="Harga beli" :value="$row ? rtrim(rtrim((string) $row->harga_beli, '0'), '.') : null" inputmode="decimal" hint="Pakai titik untuk desimal." />
        <x-form.input name="berlaku_dari" label="Berlaku dari" type="date" :value="$row ? $row->berlaku_dari->toDateString() : now()->toDateString()" />
        <x-form.input name="berlaku_sampai" label="Berlaku sampai" type="date" :value="$row && $row->berlaku_sampai ? $row->berlaku_sampai->toDateString() : null" hint="Boleh kosong (tanpa batas)." />
    </div>
    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route('web.purchasing.supplier-prices.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
