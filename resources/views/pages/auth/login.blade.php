@extends('layouts.guest')
@section('title', 'Masuk')
@section('switch', 'tenant')
@section('content')
<h1>Selamat datang</h1>
<p class="au-sub">Masuk sebagai Owner, Admin, Akuntan, Kasir, Gudang, atau Purchasing.</p>
<form method="POST" action="{{ route('web.login.store') }}">
    @csrf
    <x-form.input name="email" label="Email" type="email" autocomplete="username" required autofocus />
    <x-form.input name="password" label="Kata sandi" type="password" autocomplete="current-password" required />
    <button type="submit" class="btn btn-brand" style="width:100%;justify-content:center;padding:10px">Masuk</button>
</form>
<p class="hint" style="text-align:center;margin-top:.8rem"><a href="{{ route('web.password.request') }}">Lupa kata sandi?</a></p>

@if (\App\Services\Platform\Landing\LandingContent::registrationOpen())
<p class="hint" style="text-align:center">Belum punya akun? <a href="{{ route('web.register') }}">Daftar</a></p>
@endif
@endsection
