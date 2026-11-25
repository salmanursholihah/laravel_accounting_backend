@extends('layouts.app')
@section('title', 'Beranda')
@section('content')
<div class="card">
    <h2 style="margin:0 0 .25rem;font-size:1.1rem">Halo, {{ auth()->user()->name }}</h2>
    <p class="hint" style="margin:0">Perusahaan aktif: <b>{{ $activeCompany->nama }}</b>@if ($activeRole) ({{ $activeRole }})@endif</p>
</div>
<div class="card">
    <h3 style="margin:0 0 .6rem;font-size:.95rem">Pintasan</h3>
    @forelse ($shortcuts as $s)
        <p style="margin:.3rem 0"><a href="{{ route($s['route']) }}">{{ $s['label'] }}</a></p>
    @empty
        <p class="hint">Belum ada fitur panel yang bisa Anda akses. Gunakan aplikasi utama Kasira.</p>
    @endforelse
    <p style="margin:.6rem 0 0"><a href="{{ url('/app') }}">Buka Kasira (aplikasi utama)</a></p>
</div>
@endsection
