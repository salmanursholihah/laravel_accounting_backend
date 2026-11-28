@extends('layouts.app')
@section('title', 'Petakan Kolom Rekening Koran')
@section('content')
@php
    $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
    $sel = fn ($k) => old("map.{$k}", $guess[$k] ?? null);
@endphp
<div class="head"><h2>Impor Rekening Koran: langkah 2 dari 2</h2></div>
<div class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <div class="field"><span class="label">Rekening</span><div>{{ $bank }}</div></div>
        <div class="field"><span class="label">Periode</span><div>{{ \Carbon\Carbon::parse($meta['periode_mulai'])->format('d/m/Y') }} - {{ \Carbon\Carbon::parse($meta['periode_selesai'])->format('d/m/Y') }}</div></div>
        <div class="field"><span class="label">Saldo awal</span><div>{{ $rp($meta['saldo_awal']) }}</div></div>
        <div class="field"><span class="label">Saldo akhir</span><div>{{ $rp($meta['saldo_akhir']) }}</div></div>
    </div>
    <p class="hint">{{ $total }} baris data terbaca. Pratinjau {{ count($preview) }} baris pertama:</p>
    <div class="tbl-wrap">
        <table class="tbl">
            <thead><tr>@foreach ($names as $n)<th>{{ $n }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($preview as $r)
                    <tr>@foreach (array_keys($names) as $i)<td>{{ $r[$i] ?? '' }}</td>@endforeach</tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<form method="POST" action="{{ route('web.cashbank.statements.store') }}" class="card">
    @csrf
    @include('pages.partials._form_errors')
    <div class="grid2">
        @foreach (['tanggal' => 'Kolom tanggal', 'deskripsi' => 'Kolom deskripsi', 'saldo' => 'Kolom saldo (opsional)'] as $k => $label)
            <x-form.select :name="'map[' . $k . ']'" :label="$label" :options="$names" :value="$sel($k)" placeholder="— Tidak dipakai —" />
        @endforeach
    </div>
    <div class="field">
        <span class="label">Cara membaca nominal</span>
        <label class="check"><input type="radio" name="mode" value="dua_kolom" @checked(old('mode', 'dua_kolom') === 'dua_kolom')> Kolom debit dan kredit terpisah</label>
        <label class="check"><input type="radio" name="mode" value="satu_kolom" @checked(old('mode') === 'satu_kolom')> Satu kolom jumlah bertanda (negatif = debit/uang keluar, positif = kredit/uang masuk)</label>
    </div>
    <div class="grid2">
        <x-form.select name="map[debit]" label="Kolom debit (uang keluar)" :options="$names" :value="$sel('debit')" placeholder="— Tidak dipakai —" />
        <x-form.select name="map[kredit]" label="Kolom kredit (uang masuk)" :options="$names" :value="$sel('kredit')" placeholder="— Tidak dipakai —" />
        <x-form.select name="map[jumlah]" label="Kolom jumlah bertanda" :options="$names" :value="$sel('jumlah')" placeholder="— Tidak dipakai —" />
        <div></div>
        <x-form.select name="format_tanggal" label="Format tanggal" :options="\App\Support\Web\StatementImport::DATE_FORMATS" :value="old('format_tanggal', 'd/m/Y')" />
        <x-form.select name="format_angka" label="Format angka" :options="\App\Support\Web\StatementImport::NUMBER_FORMATS" :value="old('format_angka', 'id')" />
    </div>
    <p class="hint">Saldo awal + total kredit - total debit harus sama dengan saldo akhir, kalau tidak, simpan ditolak dan tidak ada yang tersimpan.</p>
    <div class="actions"><button type="submit" class="btn btn-brand">Simpan rekening koran</button><a href="{{ route('web.cashbank.statements.create') }}" class="btn">Kembali</a></div>
</form>
@endsection
