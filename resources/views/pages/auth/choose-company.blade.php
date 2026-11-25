@extends('layouts.guest')
@section('title', 'Pilih Perusahaan')
@section('content')
<h2 style="margin:0 0 .75rem;font-size:1.05rem">Pilih perusahaan</h2>
@error('company_id')
    <div class="alert alert-err" role="alert">{{ $message }}</div>
@enderror
@forelse ($companies as $c)
    <form method="POST" action="{{ route('web.company.select') }}" style="margin-bottom:.5rem">
        @csrf
        <input type="hidden" name="company_id" value="{{ $c['public_id'] }}">
        <button type="submit" class="btn" style="width:100%;justify-content:space-between">
            <span>{{ $c['nama'] }}</span>
            <x-ui.badge>{{ $c['role'] }}</x-ui.badge>
        </button>
    </form>
@empty
    <p class="empty">Anda belum tergabung di perusahaan mana pun. Buat perusahaan lewat aplikasi Kasira atau minta undangan.</p>
@endforelse
<form method="POST" action="{{ route('web.logout') }}" style="margin-top:1rem">
    @csrf
    <button type="submit" class="btn btn-sm">Keluar</button>
</form>
@endsection
