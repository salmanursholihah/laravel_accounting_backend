@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah' : 'Tambah') . ' Kode Pajak')
@section('content')
<form method="POST" class="card" action="{{ $isEdit ? route('web.tax.codes.update', $tax->id) : route('web.tax.codes.store') }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    @include('pages.partials._form_errors')

    <div class="grid2">
        @if ($isEdit)
            <div class="field"><span class="label">Kode</span><div><b>{{ $tax->kode }}</b> &middot; {{ strtoupper($tax->jenis) }}</div>
                <p class="hint">Kode dan jenis tidak bisa diubah. Untuk tarif baru, tambahkan versi baru dengan kode yang sama.</p></div>
            <div></div>
        @else
            <x-form.input name="kode" label="Kode" :value="$tax->kode" maxlength="30" required hint="Kode yang sama dipakai ulang untuk versi tarif baru." />
            <x-form.select name="jenis" label="Jenis" :options="['ppn' => 'PPN', 'ppnbm' => 'PPnBM', 'pph' => 'PPh']" :value="$tax->jenis" />
        @endif
        <x-form.input name="nama" label="Nama" :value="$tax->nama" maxlength="120" required />
        <x-form.input name="tarif_persen" label="Tarif (%)" type="number" step="0.0001" min="0" max="100" :value="rtrim(rtrim(number_format((float) $tax->tarif * 100, 4, '.', ''), '0'), '.')" required />
        <x-form.input name="dpp_pembilang" label="DPP pembilang" type="number" min="1" :value="$tax->dpp_pembilang" />
        <x-form.input name="dpp_penyebut" label="DPP penyebut" type="number" min="1" :value="$tax->dpp_penyebut" hint="Contoh DPP nilai lain: 11/12." />
        <x-form.input name="berlaku_dari" label="Berlaku dari" type="date" :value="$tax->berlaku_dari?->format('Y-m-d')" required />
        <x-form.input name="berlaku_sampai" label="Berlaku sampai" type="date" :value="$tax->berlaku_sampai?->format('Y-m-d')" hint="Kosongkan bila masih berlaku." />
        <x-form.select name="akun_penjualan_id" label="Akun pajak penjualan" :options="$accounts" :value="$tax->akun_penjualan_id" placeholder="— Tidak diatur —" />
        <x-form.select name="akun_pembelian_id" label="Akun pajak pembelian" :options="$accounts" :value="$tax->akun_pembelian_id" placeholder="— Tidak diatur —" />
    </div>
    @if ($isEdit)
        <x-form.checkbox name="is_aktif" label="Aktif" :checked="$tax->is_aktif" />
    @endif

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route('web.tax.codes.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
