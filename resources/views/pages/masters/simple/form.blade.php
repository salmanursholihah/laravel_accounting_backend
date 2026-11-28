@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah ' : 'Tambah ') . $screen['title'])
@section('content')
<form method="POST" class="card" action="{{ $isEdit ? route("web.masters.{$res}.update", $id) : route("web.masters.{$res}.store") }}">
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
        <x-form.input name="nama" label="Nama" :value="$row['nama'] ?? null" maxlength="120" required />
        @foreach ($screen['fields'] as $f)
            @if ($f['type'] === 'select')
                <x-form.select :name="$f['name']" :label="$f['label']" :options="$opts[$f['options']] ?? []" :value="$row[$f['name']] ?? null" :placeholder="$f['placeholder'] ?? null" />
            @else
                <x-form.input :name="$f['name']" :label="$f['label']" type="number" :value="$row[$f['name']] ?? null" :min="$f['min'] ?? null" :max="$f['max'] ?? null" />
            @endif
        @endforeach
    </div>
    @if ($isEdit)
        <x-form.checkbox name="is_aktif" label="Aktif" :checked="(bool) ($row['is_aktif'] ?? true)" />
    @endif

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route("web.masters.{$res}.index") }}" class="btn">Batal</a>
    </div>
</form>
@endsection
