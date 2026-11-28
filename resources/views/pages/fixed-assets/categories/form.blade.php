@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah' : 'Tambah') . ' Kategori Aset')
@section('content')
<form method="POST" class="card" action="{{ $isEdit ? route('web.fixed-assets.categories.update', $id) : route('web.fixed-assets.categories.store') }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    @include('pages.partials._form_errors')

    <div class="grid2">
        @if ($isEdit)
            <div class="field"><label class="label">Kode</label><input class="input" value="{{ $row['kode'] }}" disabled></div>
        @else
            <x-form.input name="kode" label="Kode" :value="$row['kode'] ?? null" maxlength="30" required />
        @endif
        <x-form.input name="nama" label="Nama" :value="$row['nama'] ?? null" maxlength="150" required />
        <x-form.select name="akun_aset_id" label="Akun aset" :options="$asetOptions" :value="$row['akun_aset_id'] ?? null" placeholder="— Pilih akun —" />
        <x-form.select name="akun_akumulasi_id" label="Akun akumulasi penyusutan" :options="$asetOptions" :value="$row['akun_akumulasi_id'] ?? null" placeholder="— Pilih akun —" />
        <x-form.select name="akun_beban_id" label="Akun beban penyusutan" :options="$bebanOptions" :value="$row['akun_beban_id'] ?? null" placeholder="— Pilih akun —" />
        <x-form.input name="umur_default_bulan" label="Umur manfaat default (bulan)" type="number" :value="$row['umur_default_bulan'] ?? null" min="1" max="600" />
    </div>
    @if ($locked)
        <p class="hint">Kategori ini sudah dipakai aset, jadi ketiga akun tidak bisa diganti. Buat kategori baru bila perlu akun lain.</p>
    @endif
    @if ($isEdit)
        <x-form.checkbox name="is_aktif" label="Aktif" :checked="(bool) ($row['is_aktif'] ?? true)" />
    @endif

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route('web.fixed-assets.categories.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
