@extends('layouts.app')
@section('title', 'Buat ' . $s['judul'])
@section('content')
<form method="POST" class="card" action="{{ route("web.stockdoc.{$doc}.store") }}">
    @csrf
    @include('pages.partials._form_errors')

    <p class="hint" style="margin-bottom:.75rem">
        Perintah mencatat saldo sistem tiap barang di satu gudang pada saat dibuat (snapshot). Hasil hitungan fisik diisi di Hasil Stok Opname.
    </p>

    <div class="grid2">
        <x-form.input name="tanggal" label="Tanggal" type="date" :value="now()->toDateString()" />
        <x-form.select name="warehouse_id" label="Gudang" :options="$lookups['warehouses']" placeholder="— Pilih gudang —" />
        <x-form.select name="mode" label="Cakupan barang" :options="['semua' => 'Semua barang yang punya saldo di gudang ini', 'pilihan' => 'Hanya barang yang saya pilih']" value="semua"
                       hint="Pilihan barang di bawah hanya dipakai bila cakupan = hanya barang yang dipilih." />
        <x-form.input name="catatan" label="Catatan" maxlength="500" />
    </div>

    <div class="field">
        <label class="label" for="item_ids">Barang yang dihitung (tahan Ctrl / Cmd untuk memilih banyak)</label>
        <select id="item_ids" name="item_ids[]" multiple size="10" class="input">
            @foreach ($lookups['items'] as $id => $text)
                <option value="{{ $id }}" @selected(in_array((string) $id, array_map('strval', (array) old('item_ids', [])), true))>{{ $text }}</option>
            @endforeach
        </select>
        @error('item_ids') <p class="err">{{ $message }}</p> @enderror
    </div>

    <div class="actions">
        <button type="submit" class="btn btn-brand">Buat Perintah</button>
        <a href="{{ route("web.stockdoc.{$doc}.index") }}" class="btn">Batal</a>
    </div>
</form>
@endsection
