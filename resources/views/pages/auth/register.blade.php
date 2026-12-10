@extends('layouts.guest')
@section('title', 'Daftar')
@section('content')
<style>.au-box{max-width:31rem}.au-2{display:grid;grid-template-columns:1fr 1fr;gap:0 12px}@media(max-width:520px){.au-2{grid-template-columns:1fr}}.hp{position:absolute;left:-9999px;height:0;overflow:hidden}.au-tab{display:flex;gap:6px;margin:0 0 12px;border-bottom:1px solid var(--line,#ddd)}.au-tab a{padding:8px 10px;font-weight:700;font-size:13px;text-decoration:none;color:var(--mut);border-bottom:2px solid transparent;margin-bottom:-1px}.au-tab a.on{color:inherit;border-color:currentColor}.au-sec{font-size:12px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:var(--mut);margin:14px 0 6px}</style>
@if (! $terbuka)
    <h1>Pendaftaran ditutup</h1>
    <p class="au-sub">Saat ini pendaftaran akun baru sedang tidak dibuka. Jika Anda sudah punya akun, silakan masuk.</p>
    <a class="btn btn-brand" style="width:100%;justify-content:center;padding:10px" href="{{ route('web.login') }}">Masuk</a>
@else
<h1>Buat akun</h1>
@if (config('registrasi.mandiri_aktif'))
    <div class="au-tab" role="tablist" aria-label="Jenis pendaftaran">
        <a href="{{ route('web.register') }}" class="on" role="tab" aria-selected="true">Perusahaan baru</a>
        <a href="{{ route('web.register.join') }}" role="tab" aria-selected="false">Bergabung ke perusahaan</a>
    </div>
@endif
<p class="au-sub">
    @if ($paket && (int) $paket->trial_days > 0)Coba {{ (int) $paket->trial_days }} hari, tanpa kartu kredit.
    @else Akun dan perusahaan pertama Anda siap dalam satu langkah.@endif
</p>
<form method="POST" action="{{ route('web.register.store') }}" autocomplete="on">
    @csrf
    <div class="hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

    <div class="au-sec" style="margin-top:0">Akun Anda</div>
    <x-form.input name="name" label="Nama lengkap" autocomplete="name" required autofocus />
    <x-form.input name="email" label="Email" type="email" autocomplete="username" required />
    <div class="au-2">
        <x-form.input name="password" label="Kata sandi" type="password" autocomplete="new-password" hint="Min. 8 karakter, ada huruf dan angka." required />
        <x-form.input name="password_confirmation" label="Ulangi kata sandi" type="password" autocomplete="new-password" required />
    </div>

    <div class="au-sec">Perusahaan pertama</div>
    <x-form.input name="nama_perusahaan" label="Nama perusahaan / usaha" autocomplete="organization" required />
    <x-form.select name="template" label="Jenis usaha" :options="['dagang' => 'Dagang (jual-beli barang)', 'jasa' => 'Jasa', 'manufaktur' => 'Manufaktur (produksi)']" value="dagang" hint="Menentukan bagan akun awal. Bisa disesuaikan nanti." />
    <div class="au-2">
        <x-form.input name="tanggal_mulai_pembukuan" label="Mulai pembukuan" type="date" :value="now()->startOfYear()->toDateString()" required />
        <div class="field" style="align-self:end"><x-form.checkbox name="is_pkp" label="Perusahaan PKP" /></div>
    </div>

    <label class="check" style="margin:6px 0 12px"><input type="checkbox" name="setuju" value="1" @checked(old('setuju')) required> Saya menyetujui syarat penggunaan layanan.</label>
    @error('setuju')<p class="err">{{ $message }}</p>@enderror
    @error('website')<p class="err">{{ $message }}</p>@enderror

    <button type="submit" class="btn btn-brand" style="width:100%;justify-content:center;padding:10px">Daftar & mulai</button>
</form>
<p class="hint" style="text-align:center;margin-top:.8rem">Sudah punya akun? <a href="{{ route('web.login') }}">Masuk</a></p>
@endif
@endsection
