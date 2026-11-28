@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah' : 'Tambah') . ' Aturan Komisi')
@section('content')
<form method="POST" class="card" action="{{ $isEdit ? route($routeBase . '.update', $id) : route($routeBase . '.store') }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    @include('pages.partials._form_errors')

    <div class="grid2">
        <x-form.input name="nama" label="Nama aturan" :value="$row['nama'] ?? null" maxlength="150" required />
        <x-form.select name="salesperson_id" label="Penjual" :options="$penjual" :value="$row['salesperson_id'] ?? null" placeholder="— Semua penjual —" />
        <x-form.select name="dasar" label="Dasar perhitungan" :options="['dpp' => 'DPP', 'subtotal' => 'Subtotal', 'total' => 'Total']" :value="$row['dasar'] ?? 'dpp'" />
        <x-form.select name="saat" label="Komisi dihitung saat" :options="['posted' => 'Faktur diposting', 'lunas' => 'Faktur lunas']" :value="$row['saat'] ?? 'posted'" />
        <x-form.input name="persen" label="Persen komisi" type="number" step="0.000001" min="0" max="100" :value="isset($row['persen']) ? rtrim(rtrim((string) $row['persen'], '0'), '.') : null" required />
        <div></div>
        <x-form.input name="berlaku_dari" label="Berlaku dari" type="date" :value="isset($row['berlaku_dari']) ? substr((string) $row['berlaku_dari'], 0, 10) : null" />
        <x-form.input name="berlaku_sampai" label="Berlaku sampai" type="date" :value="isset($row['berlaku_sampai']) ? substr((string) $row['berlaku_sampai'], 0, 10) : null" />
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
