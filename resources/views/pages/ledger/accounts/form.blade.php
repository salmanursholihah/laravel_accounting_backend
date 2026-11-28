@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah' : 'Tambah') . ' Akun')
@section('content')
<form method="POST" class="card" action="{{ $isEdit ? route('web.ledger.accounts.update', $account->id) : route('web.ledger.accounts.store') }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    @include('pages.partials._form_errors')

    @if ($isEdit && ($locked ?? false))
        <div class="alert alert-err" style="font-weight:500">Akun ini sudah punya transaksi atau merupakan akun sistem: tipe tidak bisa diubah, dan tidak bisa dijadikan induk atau dinonaktifkan.</div>
    @endif

    <div class="grid2">
        <x-form.input name="kode" label="Kode" :value="$account->kode" maxlength="20" required hint="Huruf, angka, titik, strip." />
        <x-form.input name="nama" label="Nama" :value="$account->nama" maxlength="190" required />
        <x-form.select name="tipe" label="Tipe" :options="$tipeOptions" :value="$account->tipe" />
        <x-form.input name="sub_tipe" label="Sub tipe" :value="$account->sub_tipe" maxlength="40" hint="Opsional. Contoh: cash_bank, receivable, payable, fixed_asset." />
        <x-form.select name="parent_id" label="Akun induk" :options="$parentOptions" :value="$account->parent_id" placeholder="— Tanpa induk —" hint="Hanya akun induk dengan tipe yang sama." />
        <x-form.select name="saldo_normal" label="Saldo normal" :options="$saldoOptions" :value="$account->saldo_normal" :placeholder="$isEdit ? null : 'Otomatis menurut tipe'" />
    </div>
    <x-form.checkbox name="is_header" label="Akun induk (header, tidak bisa dipakai transaksi)" :checked="$account->is_header" />
    @if ($isEdit)
        <x-form.checkbox name="is_aktif" label="Aktif" :checked="$account->is_aktif" />
    @endif

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route('web.ledger.accounts.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
