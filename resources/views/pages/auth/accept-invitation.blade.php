@extends('layouts.guest')
@section('title', 'Undangan perusahaan')
@section('content')
<h2 style="margin:0 0 .75rem;font-size:1.05rem">Undangan bergabung</h2>
@if ($masalah)
    <div class="alert alert-err" role="alert">{{ $masalah }}</div>
    <p class="hint" style="text-align:center;margin-top:.8rem"><a href="{{ route('web.company.choose') }}">Ke halaman perusahaan</a></p>
@else
    <p class="hint" style="margin:0 0 .8rem">Anda diundang bergabung ke <b>{{ $inv->perusahaan }}</b> sebagai <b>{{ $inv->role }}</b>. Undangan berlaku sampai {{ \Illuminate\Support\Carbon::parse($inv->kedaluwarsa_pada)->format('d/m/Y H:i') }}.</p>
    @if (! empty($tamu))
        {{-- Jalur C: tamu belum login --}}
        <a class="btn btn-brand" style="width:100%;justify-content:center;margin-bottom:.5rem" href="{{ route('web.invitation.register', ['token' => $token]) }}">Buat akun baru dengan {{ $inv->email }}</a>
        <a class="btn" style="width:100%;justify-content:center" href="{{ route('web.login') }}">Saya sudah punya akun, masuk</a>
        <p class="hint" style="margin-top:.6rem">Setelah masuk, Anda kembali ke halaman ini untuk menerima undangan.</p>
    @else
    <form method="POST" action="{{ route('web.invitation.accept', ['token' => $token]) }}">
        @csrf
        @include('pages.partials._form_errors')
        <button type="submit" class="btn btn-brand" style="width:100%;justify-content:center">Terima undangan</button>
    </form>
    @endif
@endif
@endsection
