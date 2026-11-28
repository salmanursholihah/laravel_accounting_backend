@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah ' : 'Buat ') . 'Pencatatan Gaji')
@section('content')
<form method="POST" class="card" action="{{ $isEdit ? route('web.hr.payroll.update', $d['id']) : route('web.hr.payroll.store') }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
        <input type="hidden" name="version" value="{{ $d['version'] }}">
    @endif
    @include('pages.partials._form_errors')

    <div class="grid2">
        <x-form.input name="tanggal" label="Tanggal" type="date" :value="$d['tanggal'] ?? now()->toDateString()" />
        <x-form.input name="periode_gaji" label="Periode gaji" type="month" :value="$d['periode_gaji'] ?? now()->format('Y-m')" hint="Satu karyawan hanya boleh sekali per periode (di dokumen yang belum Void)." />
        <x-form.input name="tanggal_bayar" label="Tanggal bayar" type="date" :value="$d['tanggal_bayar'] ?? null" />
        <x-form.select name="rekening_pembayaran_id" label="Rekening pembayaran" :options="$banks" :value="$d['rekening_pembayaran_id'] ?? null" placeholder="— Dicatat sebagai Utang Gaji (belum dibayar) —" />
    </div>
    <x-form.input name="memo" label="Memo" :value="$d['memo'] ?? null" maxlength="500" />

    <x-form.checkbox name="dari_karyawan" label="Isi otomatis dari semua karyawan aktif (baris di bawah diabaikan)" :checked="false" />

    <h3 style="margin:1rem 0 .5rem">Karyawan</h3>
    <x-form.lines name="lines" :rows="$rows" :min="1" :totals="['gaji_pokok']" :columns="[
        ['key' => 'employee_id', 'label' => 'Karyawan', 'type' => 'select', 'options' => $employees, 'placeholder' => '— Pilih karyawan —'],
        ['key' => 'gaji_pokok', 'label' => 'Gaji pokok (kosong = dari master karyawan)', 'type' => 'number', 'width' => '16rem'],
    ]" />
    <p class="hint">Tunjangan dan potongan diambil dari komponen tetap tiap karyawan di master Karyawan. Total bruto, potongan, dan bersih dihitung saat disimpan. Pakai titik untuk desimal.</p>

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan Draft</button>
        <a href="{{ $isEdit ? route('web.hr.payroll.show', $d['id']) : route('web.hr.payroll.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
