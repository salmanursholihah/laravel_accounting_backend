@extends('layouts.app')
@section('title', 'Impor Pesanan CSV')
@section('content')
<form method="POST" class="card" action="{{ route('web.sales.ecommerce.import.store') }}" enctype="multipart/form-data">
    @csrf
    @include('pages.partials._form_errors')
    <div class="grid2">
        <x-form.select name="connection_id" label="Toko" :options="$conns" placeholder="— Pilih toko —" />
        <div class="field">
            <label class="label" for="berkas">Berkas CSV</label>
            <input id="berkas" name="berkas" type="file" accept=".csv,.txt" class="input">
            @error('berkas')<p class="err">{{ $message }}</p>@enderror
        </div>
    </div>
    <p class="hint">Baris judul (huruf kecil): <code>order_id,tanggal,kode_barang,qty,harga,pembeli,telepon,catatan</code>. Pemisah koma atau titik koma. Baris dengan order_id sama digabung menjadi satu pesanan; harga kosong memakai harga jual barang.</p>
    <div class="actions">
        <button type="submit" class="btn btn-brand">Impor</button>
        <a href="{{ route('web.sales.ecommerce.index') }}" class="btn">Kembali</a>
    </div>
</form>
@if ($hasil && $hasil['galat'])
    <div class="card" style="margin-top:1rem">
        <h3 style="margin:0 0 .5rem;font-size:.95rem">Pesanan yang gagal</h3>
        <ul>@foreach ($hasil['galat'] as $oid => $msg)<li><strong>{{ $oid }}</strong>: {{ $msg }}</li>@endforeach</ul>
    </div>
@endif
@endsection
