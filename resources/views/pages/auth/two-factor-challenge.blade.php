@extends('layouts.guest')
@section('title', 'Verifikasi dua langkah')
@section('content')
<p style="margin:0 0 .8rem">Masukkan kode 6 digit dari aplikasi authenticator Anda. Kehilangan ponsel? Pakai salah satu kode pemulihan (contoh: <code>ab12c-de34f</code>).</p>
<form method="POST" action="{{ route('web.two-factor.verify') }}">
    @csrf
    <x-form.input name="code" label="Kode verifikasi atau kode pemulihan" type="text" inputmode="text" autocomplete="one-time-code" required autofocus />
    <button type="submit" class="btn btn-brand" style="width:100%;justify-content:center">Verifikasi</button>
</form>
<form method="POST" action="{{ route('web.two-factor.cancel') }}" style="margin-top:.8rem;text-align:center">
    @csrf
    <button type="submit" class="btn btn-sm">Kembali ke halaman masuk</button>
</form>
@endsection
