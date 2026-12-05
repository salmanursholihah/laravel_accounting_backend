@extends('layouts.guest')
@section('title', 'Masuk Super Admin')
@section('content')
<form method="POST" action="{{ route('sa.login.store') }}">
    @csrf
    <x-form.input name="email" label="Email" type="email" autocomplete="username" required autofocus />
    <x-form.input name="password" label="Kata sandi" type="password" autocomplete="current-password" required />
    <button type="submit" class="btn btn-brand" style="width:100%;justify-content:center">Masuk ke Platform</button>
</form>
<p class="hint" style="text-align:center;margin-top:.8rem">Khusus pengelola platform. Verifikasi dua langkah wajib.</p>
@endsection
