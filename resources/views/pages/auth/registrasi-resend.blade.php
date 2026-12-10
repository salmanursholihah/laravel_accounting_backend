@extends('layouts.guest')
@section('title', 'Kirim ulang verifikasi')
@section('content')
<h1>Kirim ulang verifikasi</h1>
<p class="au-sub">Masukkan email yang Anda pakai saat mendaftar dengan kode perusahaan.</p>
<form method="POST" action="{{ route('web.registrasi.resend.store') }}">
    @csrf
    <x-form.input name="email" label="Email" type="email" autocomplete="username" required autofocus />
    <button type="submit" class="btn btn-brand" style="width:100%;justify-content:center;padding:10px">Kirim tautan</button>
</form>
<p class="hint" style="text-align:center;margin-top:.8rem"><a href="{{ route('web.login') }}">Kembali ke halaman masuk</a></p>
@endsection
