@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah ' : 'Tambah ') . $screen['title'])
@section('content')
<form method="POST" class="card"
      action="{{ $isEdit ? route("web.stock.{$res}.update", $id) : route("web.stock.{$res}.store") }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    @include('pages.partials._form_errors')

    <div class="grid2">
        @foreach ($screen['fields'] as $f)
            @php($val = $row[$f['name']] ?? null)
            @if ($f['type'] === 'select')
                <x-form.select :name="$f['name']" :label="$f['label']" :options="$opts[$f['options']] ?? []" :value="$val" :placeholder="$f['placeholder'] ?? null" />
            @elseif ($f['type'] === 'textarea')
                <div style="grid-column:1/-1"><x-form.textarea :name="$f['name']" :label="$f['label']" :value="$val" /></div>
            @elseif ($f['type'] === 'checkbox')
                <x-form.checkbox :name="$f['name']" :label="$f['label']" :checked="(bool) $val" />
            @else
                <x-form.input :name="$f['name']" :label="$f['label']" :type="$f['type']" :value="$val" :hint="$f['hint'] ?? null"
                              :maxlength="$f['max'] ?? null" :step="$f['step'] ?? null" :min="$f['min'] ?? null" :required="$f['required'] ?? false" />
            @endif
        @endforeach
    </div>
    @if ($isEdit)
        <x-form.checkbox name="is_aktif" label="Aktif" :checked="(bool) ($row['is_aktif'] ?? true)" />
    @endif

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route("web.stock.{$res}.index") }}" class="btn">Batal</a>
    </div>
</form>
@endsection
