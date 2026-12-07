@extends('layouts.guest')
@section('title', 'Masuk Super Admin')
@section('switch', 'platform')
@section('content')
<h1>Masuk Platform</h1>
<p class="au-sub">Khusus pengelola platform. Verifikasi dua langkah wajib.</p>
<form method="POST" action="{{ route('sa.login.store') }}">
    @csrf
    <x-form.input name="email" label="Email" type="email" autocomplete="username" required autofocus />
    <x-form.input name="password" label="Kata sandi" type="password" autocomplete="current-password" required />
    <button type="submit" class="btn btn-brand" style="width:100%;justify-content:center;padding:10px">Masuk ke Platform</button>
</form>
@endsection
