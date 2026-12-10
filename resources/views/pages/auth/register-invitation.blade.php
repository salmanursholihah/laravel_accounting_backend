@extends('layouts.guest')
@section('title', 'Buat akun dari undangan')
@section('content')
<style>.au-box{max-width:31rem}.au-2{display:grid;grid-template-columns:1fr 1fr;gap:0 12px}@media(max-width:520px){.au-2{grid-template-columns:1fr}}</style>
<h1>Buat akun dari undangan</h1>
@if ($masalah)
    <div class="alert alert-err" role="alert">{{ $masalah }}</div>
    <p class="hint" style="text-align:center;margin-top:.8rem"><a href="{{ route('web.login') }}">Ke halaman masuk</a></p>
@else
    <p class="au-sub">Anda diundang bergabung ke <b>{{ $inv->perusahaan }}</b> sebagai <b>{{ $inv->role }}</b>. Undangan berlaku sampai {{ \Illuminate\Support\Carbon::parse($inv->kedaluwarsa_pada)->format('d/m/Y H:i') }}.</p>
    <form method="POST" action="{{ route('web.invitation.register.store', ['token' => $token]) }}" autocomplete="on">
        @csrf
        <x-form.input name="email" label="Email" type="email" :value="$inv->email" autocomplete="username" readonly hint="Akun harus memakai email yang diundang." />
        <x-form.input name="name" label="Nama lengkap" autocomplete="name" required autofocus />
        <div class="au-2">
            <x-form.input name="password" label="Kata sandi" type="password" autocomplete="new-password" hint="Min. 8 karakter, ada huruf dan angka." required />
            <x-form.input name="password_confirmation" label="Ulangi kata sandi" type="password" autocomplete="new-password" required />
        </div>
        <label class="check" style="margin:6px 0 12px"><input type="checkbox" name="setuju" value="1" @checked(old('setuju')) required> Saya menyetujui syarat penggunaan layanan.</label>
        @error('setuju')<p class="err">{{ $message }}</p>@enderror
        <button type="submit" class="btn btn-brand" style="width:100%;justify-content:center;padding:10px">Buat akun & bergabung</button>
    </form>
    <p class="hint" style="text-align:center;margin-top:.8rem">Sudah punya akun dengan email ini? <a href="{{ route('web.login') }}">Masuk</a>, lalu buka kembali tautan undangan.</p>
@endif
@endsection
