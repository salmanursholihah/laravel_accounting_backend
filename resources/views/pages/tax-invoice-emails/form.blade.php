@extends('layouts.app')
@section('title', 'Kirim Email Faktur Pajak')
@section('content')
<form method="POST" class="card" action="{{ route('web.tax.invoice-emails.store') }}">
    @csrf
    @include('pages.partials._form_errors')
    <div class="grid2">
        <x-form.select name="sales_invoice_id" label="Faktur pajak" :options="$options" :value="$row['sales_invoice_id'] ?? null" placeholder="— Pilih faktur —" />
        <x-form.input name="email_tujuan" label="Email tujuan" type="email" maxlength="190" hint="Kosongkan untuk memakai email kontak pelanggan." />
        <x-form.input name="tanggal" label="Tanggal" type="date" :value="$row['tanggal'] ?? null" required />
    </div>
    <x-form.input name="pesan" label="Pesan tambahan" maxlength="1000" />
    <div class="actions">
        <button type="submit" class="btn btn-brand">Kirim</button>
        <a href="{{ route('web.tax.invoice-emails.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
