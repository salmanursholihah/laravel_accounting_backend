@extends('layouts.app')
@section('title', 'Tambah Transfer Anggaran')
@section('content')
<form method="POST" class="card" action="{{ route('web.ledger.budget-transfers.store') }}">
    @csrf
    @include('pages.partials._form_errors')
    <div class="grid2">
        <x-form.input name="tanggal" label="Tanggal" type="date" :value="$row['tanggal'] ?? null" required />
        <x-form.input name="nominal" label="Nominal" type="number" min="0" step="0.0001" required />
        <x-form.select name="budget_asal_id" label="Anggaran asal" :options="$labels" placeholder="— Pilih —" />
        <x-form.select name="budget_tujuan_id" label="Anggaran tujuan" :options="$labels" placeholder="— Pilih —" />
    </div>
    <x-form.input name="keterangan" label="Keterangan" maxlength="500" />
    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route('web.ledger.budget-transfers.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
