@extends('layouts.app')
@section('title', 'Ubah Penomoran ' . $row['label'])
@section('content')
<form method="POST" class="card" action="{{ route('web.accounting.numbering.update', $row['doc_type']) }}">
    @csrf
    @method('PUT')
    @include('pages.partials._form_errors')

    <p>Nomor berikut saat ini: <b>{{ $row['contoh_berikut'] }}</b></p>
    <div class="grid2">
        <x-form.input name="prefix" label="Prefix" :value="$row['prefix']" maxlength="20" required hint="Huruf, angka, titik, strip, garis bawah." />
        <x-form.select name="reset" label="Reset nomor urut" :options="$resetOptions" :value="$row['reset']"
            hint="Reset bulanan mewajibkan format memuat {YYYY} atau {YY} dan {MM}." />
    </div>
    <x-form.input name="format" label="Format" :value="$row['format']" maxlength="100" required
        hint="Token: {PREFIX} {YYYY} {YY} {MM} {SEQ:n}. Wajib memuat {SEQ}." />

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route('web.accounting.numbering.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
