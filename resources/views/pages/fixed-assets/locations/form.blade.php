@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah' : 'Tambah') . ' Lokasi Aset')
@section('content')
<form method="POST" class="card" action="{{ $isEdit ? route('web.fixed-assets.locations.update', $id) : route('web.fixed-assets.locations.store') }}">
    @csrf
    @if ($isEdit)@method('PUT')@endif
    @include('pages.partials._form_errors')
    <div class="grid2">
        <x-form.input name="kode" label="Kode" :value="$row['kode'] ?? null" maxlength="30" />
        <x-form.input name="nama" label="Nama" :value="$row['nama'] ?? null" maxlength="150" />
        <x-form.select name="parent_id" label="Lokasi induk" :options="$parents" :value="$row['parent_id'] ?? null" placeholder="— Tanpa induk (tingkat atas) —" />
    </div>
    @if ($isEdit)
        <x-form.checkbox name="is_aktif" label="Aktif" :checked="(bool) ($row['is_aktif'] ?? true)" />
    @endif
    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route('web.fixed-assets.locations.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
