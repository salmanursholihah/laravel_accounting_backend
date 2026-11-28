@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah' : 'Tambah') . ' Kontak')
@section('content')
<form method="POST" class="card" action="{{ $isEdit ? route('web.hr.contacts.update', $id) : route('web.hr.contacts.store') }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    @include('pages.partials._form_errors')

    <div class="grid2">
        <x-form.input name="kode" label="Kode" :value="$row['kode'] ?? null" maxlength="30" required />
        <x-form.input name="nama" label="Nama" :value="$row['nama'] ?? null" maxlength="150" required />
        <x-form.input name="telepon" label="Telepon" :value="$row['telepon'] ?? null" maxlength="40" />
        <x-form.input name="email" label="Email" type="email" :value="$row['email'] ?? null" maxlength="150" />
        <x-form.input name="kota" label="Kota" :value="$row['kota'] ?? null" maxlength="100" />
        <x-form.input name="npwp" label="NPWP" :value="$row['npwp'] ?? null" maxlength="30" />
    </div>
    <x-form.textarea name="alamat" label="Alamat" :value="$row['alamat'] ?? null" />
    @if ($isEdit)
        <x-form.checkbox name="is_aktif" label="Aktif" :checked="$row['is_aktif']" />
    @endif

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route('web.hr.contacts.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
