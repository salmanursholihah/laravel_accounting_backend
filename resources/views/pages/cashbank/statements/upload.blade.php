@extends('layouts.app')
@section('title', 'Impor Rekening Koran')
@section('content')
<div class="head"><h2>Impor Rekening Koran: langkah 1 dari 2</h2></div>
<form method="POST" action="{{ route('web.cashbank.statements.read') }}" class="card" enctype="multipart/form-data">
    @csrf
    @include('pages.partials._form_errors')
    <div class="grid2">
        <x-form.select name="bank_account_id" label="Rekening bank" :options="$banks" :value="null" placeholder="— Pilih rekening —" />
        <div></div>
        <x-form.input name="periode_mulai" label="Periode mulai" type="date" :value="null" />
        <x-form.input name="periode_selesai" label="Periode selesai" type="date" :value="null" />
        <x-form.input name="saldo_awal" label="Saldo awal (menurut koran)" :value="null" inputmode="decimal" hint="Pakai titik untuk desimal; boleh negatif." />
        <x-form.input name="saldo_akhir" label="Saldo akhir (menurut koran)" :value="null" inputmode="decimal" />
    </div>
    <div class="field">
        <label class="label" for="berkas">Berkas CSV</label>
        <input id="berkas" name="berkas" type="file" accept=".csv,.txt" class="input">
        @error('berkas')<p class="err">{{ $message }}</p>@enderror
        <p class="hint">Pemisah (koma, titik koma, tab) dikenali otomatis. Maksimal 2.000 baris.</p>
    </div>
    <div class="field">
        <label class="label" for="tempel">Atau tempel isi CSV di sini</label>
        <textarea id="tempel" name="tempel" rows="6" class="input">{{ old('tempel') }}</textarea>
    </div>
    <x-form.checkbox name="ada_judul" label="Baris pertama adalah judul kolom" :checked="true" />
    <div class="actions"><button type="submit" class="btn btn-brand">Lanjut: petakan kolom</button><a href="{{ route('web.cashbank.statements.index') }}" class="btn">Batal</a></div>
</form>
@endsection
