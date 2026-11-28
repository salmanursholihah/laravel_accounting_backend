@extends('layouts.app')
@section('title', 'Buat Tagihan VA / QRIS')
@section('content')
<form method="POST" class="card" action="{{ route('web.cashbank.va.store') }}">
    @csrf
    @include('pages.partials._form_errors')
    <div class="grid2">
        <x-form.select name="sales_invoice_id" label="Faktur penjualan" :options="$invoices" :value="$row['sales_invoice_id'] ?? null" placeholder="— Pilih faktur —"
            hint="Hanya faktur Posted yang masih punya sisa tagihan." />
        <x-form.select name="channel" label="Jenis tagihan" :options="$channels" :value="$row['channel'] ?? 'va'" />
        <x-form.select name="bank" label="Bank (khusus VA)" :options="$banks" :value="$row['bank'] ?? 'bca'" placeholder="—" />
    </div>
    <div class="actions">
        <button type="submit" class="btn btn-brand">Buat tagihan</button>
        <a href="{{ route('web.cashbank.va.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
