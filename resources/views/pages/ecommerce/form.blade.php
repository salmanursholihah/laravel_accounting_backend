@extends('layouts.app')
@section('title', 'Koneksi Toko Baru')
@section('content')
<form method="POST" class="card" action="{{ route('web.sales.ecommerce.store') }}">
    @csrf
    @include('pages.partials._form_errors')
    <div class="grid2">
        <x-form.input name="nama" label="Nama toko" maxlength="120" required />
        <x-form.input name="toko_id" label="Kode toko" maxlength="80" hint="Huruf, angka, strip. Mis. nexora-web." required />
        <x-form.select name="contact_id" label="Pelanggan bawaan" :options="$customers" placeholder="— Pilih pelanggan —"
            hint="Semua pesanan toko dicatat atas pelanggan ini. Buat pelanggan khusus, mis. 'Pelanggan Toko Online'." />
    </div>
    <div class="actions">
        <button type="submit" class="btn btn-brand">Buat koneksi</button>
        <a href="{{ route('web.sales.ecommerce.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
