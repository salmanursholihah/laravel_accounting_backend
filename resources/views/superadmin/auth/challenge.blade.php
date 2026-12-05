@extends('layouts.guest')
@section('title', 'Verifikasi dua langkah')
@section('content')
<form method="POST" action="{{ route('sa.2fa.verify') }}">
    @csrf
    <x-form.input name="code" label="Kode dari aplikasi autentikator (atau kode pemulihan)" autocomplete="one-time-code" required autofocus />
    <button type="submit" class="btn btn-brand" style="width:100%;justify-content:center">Verifikasi</button>
</form>
<p class="hint" style="text-align:center;margin-top:.8rem"><a href="{{ route('sa.login') }}">Kembali</a></p>
@endsection
