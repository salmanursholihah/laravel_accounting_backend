@extends('layouts.app')
@section('title', 'Keamanan Akun')
@section('content')
<div class="head"><h2>Keamanan Akun</h2></div>

<div class="card">
    <h3>Verifikasi dua langkah (2FA)</h3>

    @if ($recoveryCodes)
        <div class="alert alert-ok" role="status">
            <p style="margin:0 0 .5rem"><b>Kode pemulihan.</b> Simpan di tempat aman. Setiap kode hanya bisa dipakai sekali dan tidak akan ditampilkan lagi.</p>
            <pre style="margin:0;font-size:15px;line-height:1.7">@foreach ($recoveryCodes as $c){{ $c }}
@endforeach</pre>
        </div>
    @endif

    @if ($enabled)
        <p><span class="badge badge-ok">Aktif</span> Saat masuk, Anda diminta kode dari aplikasi authenticator. Sisa kode pemulihan: <b>{{ $codesLeft }}</b>.</p>

        <div class="grid2">
            <form method="POST" action="{{ route('web.security.two-factor.recovery') }}">
                @csrf
                <h3>Buat kode pemulihan baru</h3>
                <x-form.input name="password" label="Kata sandi saat ini" type="password" autocomplete="current-password" required />
                <div class="actions"><button type="submit" class="btn">Buat ulang kode</button></div>
            </form>
            <form method="POST" action="{{ route('web.security.two-factor.disable') }}">
                @csrf
                <h3>Matikan 2FA</h3>
                <x-form.input name="password" label="Kata sandi saat ini" type="password" autocomplete="current-password" required />
                <div class="actions"><button type="submit" class="btn btn-danger">Matikan</button></div>
            </form>
        </div>
    @elseif ($pending)
        <p><span class="badge">Menunggu konfirmasi</span></p>
        <ol style="margin:.5rem 0 1rem 1.2rem">
            <li>Buka aplikasi authenticator (Google Authenticator, Microsoft Authenticator, Authy, dsb.).</li>
            <li>Pilih tambah akun dengan <b>memasukkan kunci setelan</b>, lalu isi kunci di bawah. Jenis: berbasis waktu.</li>
            <li>Masukkan kode 6 digit yang muncul untuk menyelesaikan.</li>
        </ol>
        <div class="field">
            <label class="label" for="kunci">Kunci setelan</label>
            <input id="kunci" class="input" type="text" value="{{ $secretGrouped }}" readonly onfocus="this.select()">
            <p class="hint">Alamat setelan (untuk aplikasi yang mendukung): <span style="word-break:break-all">{{ $uri }}</span></p>
        </div>
        <form method="POST" action="{{ route('web.security.two-factor.confirm') }}">
            @csrf
            <x-form.input name="code" label="Kode 6 digit" type="text" inputmode="numeric" autocomplete="one-time-code" required />
            <div class="actions">
                <button type="submit" class="btn btn-brand">Konfirmasi dan aktifkan</button>
            </div>
        </form>
        <form method="POST" action="{{ route('web.security.two-factor.disable') }}" style="margin-top:1rem">
            @csrf
            <x-form.input name="password" label="Batalkan pengaktifan (isi kata sandi)" type="password" autocomplete="current-password" />
            <div class="actions"><button type="submit" class="btn btn-sm">Batalkan</button></div>
        </form>
    @else
        <p><span class="badge badge-off">Nonaktif</span> Tambahkan lapisan kedua saat masuk: kode 6 digit dari ponsel Anda, selain kata sandi.</p>
        <form method="POST" action="{{ route('web.security.two-factor.start') }}">
            @csrf
            <div class="actions"><button type="submit" class="btn btn-brand">Aktifkan 2FA</button></div>
        </form>
    @endif
</div>
<p class="hint">Catatan: 2FA melindungi login lewat panel web. Setelah diaktifkan, kata sandi saja tidak cukup untuk masuk ke panel.</p>
@endsection
