@extends('layouts.guest')
@section('title', $judul)
@section('content')
<h1>{{ $judul }}</h1>
<p class="au-sub">{{ $pesan }}</p>
<a class="btn btn-brand" style="width:100%;justify-content:center;padding:10px" href="{{ route('web.login') }}">Ke halaman masuk</a>
@if ($tampilKirimUlang && config('registrasi.mandiri_aktif'))
    <p class="hint" style="text-align:center;margin-top:.8rem">Tidak menerima email? <a href="{{ route('web.registrasi.resend') }}">Kirim ulang email verifikasi</a></p>
@endif
@endsection
