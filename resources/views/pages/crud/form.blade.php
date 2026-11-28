@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah ' : 'Tambah ') . $judul)
@section('content')
<form method="POST" class="card" action="{{ $isEdit ? route($routeBase . '.update', $id) : route($routeBase . '.store') }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    @include('pages.partials._form_errors')

    <div class="grid2">
        @foreach ($fields as $f)
            @if (($f['type'] ?? 'text') === 'select')
                <x-form.select :name="$f['name']" :label="$f['label']" :options="$options[$f['options']] ?? []" :value="$row[$f['name']] ?? null" :placeholder="($f['required'] ?? false) ? '— Pilih —' : '— Kosong —'" :hint="$f['hint'] ?? null" />
            @else
                <x-form.input :name="$f['name']" :label="$f['label']" :type="$f['type'] ?? 'text'" :value="$row[$f['name']] ?? null"
                    :step="$f['step'] ?? null" :min="$f['min'] ?? null" :max="$f['max'] ?? null" :maxlength="$f['maxlength'] ?? null"
                    :required="$f['required'] ?? false" :hint="$f['hint'] ?? null" />
            @endif
        @endforeach
    </div>
    @if ($isEdit)
        <x-form.checkbox name="is_aktif" label="Aktif" :checked="(bool) ($row['is_aktif'] ?? true)" />
    @endif

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route($routeBase . '.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
