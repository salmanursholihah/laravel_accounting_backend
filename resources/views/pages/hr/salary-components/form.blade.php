@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah' : 'Tambah') . ' Komponen Gaji')
@section('content')
<form method="POST" class="card" action="{{ $isEdit ? route('web.hr.salary-components.update', $id) : route('web.hr.salary-components.store') }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    @include('pages.partials._form_errors')

    <div class="grid2">
        <x-form.input name="kode" label="Kode" :value="$row['kode'] ?? null" maxlength="30" required />
        <x-form.input name="nama" label="Nama" :value="$row['nama'] ?? null" maxlength="120" required />
        <x-form.select name="tipe" label="Tipe" :options="$tipeOptions" :value="$row['tipe']" hint="Tipe komponen yang sudah dipakai tidak bisa diubah." />
        <x-form.combobox name="akun_id" label="Akun" :options="$accountOptions" :value="$row['akun_id'] ?? null" placeholder="Ketik huruf pertama nama akun, atau kosongkan"
            hint="Wajib untuk Tunjangan (akun Beban/HPP) dan Potongan lain (akun Kewajiban/Aset). PPh 21 dan BPJS memakai akun sistem." />
    </div>
    <x-form.checkbox name="kena_pajak" label="Kena pajak (masuk penghasilan bruto untuk PPh 21)" :checked="$row['kena_pajak']" />
    @if ($isEdit)
        <x-form.checkbox name="is_aktif" label="Aktif" :checked="$row['is_aktif']" />
    @endif

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route('web.hr.salary-components.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
