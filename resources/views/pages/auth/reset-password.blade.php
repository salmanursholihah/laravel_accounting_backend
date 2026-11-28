@extends('layouts.guest')
@section('title', 'Buat kata sandi baru')
@section('content')
<form method="POST" action="{{ route('web.password.update') }}">
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <x-form.input name="email" label="Email" type="email" autocomplete="username" :value="$email" required />
    <x-form.input name="password" label="Kata sandi baru" type="password" autocomplete="new-password" hint="Minimal 8 karakter." required autofocus />
    <x-form.input name="password_confirmation" label="Ulangi kata sandi baru" type="password" autocomplete="new-password" required />
    <button type="submit" class="btn btn-brand" style="width:100%;justify-content:center">Simpan kata sandi</button>
</form>
<p class="hint" style="text-align:center;margin-top:.8rem"><a href="{{ route('web.password.request') }}">Minta tautan baru</a></p>
@endsection
