@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah' : 'Tambah') . ' Target Penjualan')
@section('content')
<form method="POST" class="card" action="{{ $isEdit ? route($routeBase . '.update', $id) : route($routeBase . '.store') }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    @include('pages.partials._form_errors')

    <div class="grid2">
        <x-form.input name="nama" label="Nama target" :value="$row['nama'] ?? null" maxlength="150" required />
        <x-form.select name="salesperson_id" label="Penjual" :options="$penjual" :value="$row['salesperson_id'] ?? null" placeholder="— Semua penjual —" />
        <x-form.input name="periode_awal" label="Periode awal" type="date" :value="isset($row['periode_awal']) ? substr((string) $row['periode_awal'], 0, 10) : null" required />
        <x-form.input name="periode_akhir" label="Periode akhir" type="date" :value="isset($row['periode_akhir']) ? substr((string) $row['periode_akhir'], 0, 10) : null" required />
        <x-form.select name="dasar" label="Dasar penjualan" :options="['dpp' => 'DPP', 'subtotal' => 'Subtotal', 'total' => 'Total']" :value="$row['dasar'] ?? 'dpp'" />
        <x-form.input name="nilai_target" label="Nilai target" type="number" step="0.0001" min="0" :value="isset($row['nilai_target']) ? rtrim(rtrim((string) $row['nilai_target'], '0'), '.') : null" required />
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
