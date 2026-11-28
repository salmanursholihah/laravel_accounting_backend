@extends('layouts.app')
@section('title', ($isEdit ? 'Ubah' : 'Tambah') . ' Rekening Kas/Bank')
@section('content')
<form method="POST" class="card" action="{{ $isEdit ? route('web.cashbank.accounts.update', $bank->id) : route('web.cashbank.accounts.store') }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif
    @include('pages.partials._form_errors')

    @if ($isEdit)
        <div class="field"><span class="label">Akun</span><div><b>{{ $bank->account?->kode }}</b> {{ $bank->account?->nama }}</div>
            <p class="hint">Akun tidak bisa diganti karena histori jurnal menempel pada akun.</p></div>
    @else
        <p class="hint" style="margin:0 0 1rem">Pilih akun Kas/Bank yang sudah ada, atau isi akun baru (dibuat sekalian sebagai akun Kas/Bank).</p>
        <x-form.select name="account_id" label="Akun yang sudah ada" :options="$freeAccounts" :value="null" placeholder="— Buat akun baru —" />
        <div class="grid2">
            <x-form.input name="akun_baru_kode" label="Kode akun baru" maxlength="20" hint="Diabaikan bila akun yang ada dipilih." />
            <x-form.input name="akun_baru_nama" label="Nama akun baru" maxlength="190" />
            <x-form.select name="akun_baru_parent_id" label="Induk akun baru" :options="$parentOptions" placeholder="— Tanpa induk —" />
        </div>
    @endif

    <div class="grid2">
        <x-form.input name="nama_bank" label="Nama bank" :value="$bank->nama_bank" maxlength="100" />
        <x-form.input name="no_rekening" label="No. rekening" :value="$bank->no_rekening" maxlength="50" />
        <x-form.input name="atas_nama" label="Atas nama" :value="$bank->atas_nama" maxlength="150" />
    </div>
    <x-form.checkbox name="is_kas" label="Kas tunai (bukan rekening bank)" :checked="$bank->is_kas" />
    @if ($isEdit)
        <x-form.checkbox name="is_aktif" label="Aktif" :checked="$bank->is_aktif" />
    @endif

    <div class="actions">
        <button type="submit" class="btn btn-brand">Simpan</button>
        <a href="{{ route('web.cashbank.accounts.index') }}" class="btn">Batal</a>
    </div>
</form>
@endsection
