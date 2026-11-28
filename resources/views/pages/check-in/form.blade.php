@extends('layouts.app')
@section('title', 'Catat Check In')
@section('content')
<form method="POST" class="card" action="{{ route('web.sales.check-ins.store') }}">
    @csrf
    @include('pages.partials._form_errors')
    <div class="grid2">
        <x-form.select name="contact_id" label="Kontak / pelanggan" :options="$kontak" :value="$row['contact_id'] ?? null" placeholder="— Tanpa kontak —" />
        <x-form.input name="waktu" label="Waktu" type="datetime-local" :value="$row['waktu'] ?? null" />
        <x-form.input name="aktivitas" label="Aktivitas" maxlength="120" hint="Mis. survei lokasi, instalasi, kunjungan penagihan." />
        <x-form.input name="latitude" label="Latitude" type="number" step="any" hint="Opsional, -90 sampai 90." />
        <x-form.input name="longitude" label="Longitude" type="number" step="any" hint="Opsional, -180 sampai 180." />
    </div>
    <x-form.input name="catatan" label="Catatan" maxlength="500" />
    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route('web.sales.check-ins.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
