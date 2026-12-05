@extends('layouts.guest')
@section('title', 'Aktifkan 2FA')
@section('content')
@if ($recoveryCodes)
    <p><b>Simpan kode pemulihan ini.</b> Hanya tampil sekali.</p>
    <pre class="card" style="padding:.8rem">{{ implode("\n", $recoveryCodes) }}</pre>
    <a class="btn btn-brand" href="{{ route('sa.dashboard') }}">Lanjut ke dashboard</a>
@elseif ($secret)
    <p>Tambahkan kunci ini ke aplikasi autentikator, lalu masukkan kode 6 digit.</p>
    <p><code>{{ $secretGrouped }}</code></p>
    <p class="hint" style="word-break:break-all">{{ $uri }}</p>
    <form method="POST" action="{{ route('sa.2fa.confirm') }}">
        @csrf
        <x-form.input name="code" label="Kode 6 digit" autocomplete="one-time-code" required autofocus />
        <button type="submit" class="btn btn-brand" style="width:100%;justify-content:center">Konfirmasi</button>
    </form>
@else
    <p>Akun Super Admin wajib memakai verifikasi dua langkah sebelum bisa membuka menu platform.</p>
    <form method="POST" action="{{ route('sa.2fa.start') }}">@csrf<button type="submit" class="btn btn-brand" style="width:100%;justify-content:center">Mulai aktivasi</button></form>
@endif
<form method="POST" action="{{ route('sa.logout') }}" style="margin-top:.8rem">@csrf<button class="btn btn-sm" type="submit">Keluar</button></form>
@endsection
