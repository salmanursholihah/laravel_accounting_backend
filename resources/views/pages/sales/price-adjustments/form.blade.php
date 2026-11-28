@extends('layouts.app')
@section('title', $row ? 'Ubah penyesuaian harga/diskon' : 'Tambah penyesuaian harga/diskon')
@section('content')
<form method="POST" class="card" action="{{ $row ? route('web.sales.price-adjustments.update', $row->id) : route('web.sales.price-adjustments.store') }}">
    @csrf
    @if ($row) @method('PUT') @endif
    @include('pages.partials._form_errors')
    <div class="grid2">
        <x-form.input name="nama" label="Nama" :value="$row?->nama" maxlength="150" />
        <x-form.select name="berlaku_untuk" label="Berlaku untuk" :options="$scopes" :value="old('berlaku_untuk', $row?->berlaku_untuk ?? 'semua')" />
        <x-form.input name="tanggal_mulai" label="Tanggal mulai" type="date" :value="$row?->tanggal_mulai?->toDateString()" hint="Boleh kosong." />
        <x-form.input name="tanggal_selesai" label="Tanggal selesai" type="date" :value="$row?->tanggal_selesai?->toDateString()" hint="Boleh kosong." />
    </div>
    <x-form.checkbox name="is_aktif" label="Aktif" :checked="old('is_aktif', $row?->is_aktif ?? true)" />

    <h3 style="margin:1rem 0 .5rem">Rincian</h3>
    <x-form.lines name="lines" :rows="$rows" :min="1" :columns="[
        ['key' => 'item_id', 'label' => 'Barang', 'type' => 'select', 'options' => $items, 'placeholder' => '— Pilih barang —'],
        ['key' => 'customer_category_id', 'label' => 'Kategori pelanggan', 'type' => 'select', 'options' => $categories, 'placeholder' => '—', 'width' => '12rem'],
        ['key' => 'harga', 'label' => 'Harga khusus', 'type' => 'number', 'width' => '10rem'],
        ['key' => 'diskon_persen', 'label' => 'Diskon %', 'type' => 'number', 'width' => '7rem'],
        ['key' => 'qty_minimum', 'label' => 'Qty minimum', 'type' => 'number', 'width' => '8rem'],
    ]" />
    <p class="hint">Setiap baris wajib mengisi harga khusus atau diskon. Kategori pelanggan wajib bila "Berlaku untuk" = per kategori pelanggan, dan diabaikan bila untuk semua pelanggan. Pakai titik untuk desimal.</p>

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route('web.sales.price-adjustments.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
