@extends('layouts.guest')
@section('title', 'Lupa kata sandi')
@section('content')
<p class="hint" style="margin:0 0 .8rem">Masukkan email akun Anda. Kami kirim tautan untuk membuat kata sandi baru.</p>
<form method="POST" action="{{ route('web.password.email') }}">
    @csrf
    <x-form.input name="email" label="Email" type="email" autocomplete="username" required autofocus />
    <button type="submit" class="btn btn-brand" style="width:100%;justify-content:center">Kirim tautan reset</button>
</form>
<p class="hint" style="text-align:center;margin-top:.8rem"><a href="{{ route('web.login') }}">Kembali ke halaman masuk</a></p>
@endsection
