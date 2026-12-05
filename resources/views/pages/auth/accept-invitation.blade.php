@extends('layouts.guest')
@section('title', 'Undangan perusahaan')
@section('content')
<h2 style="margin:0 0 .75rem;font-size:1.05rem">Undangan bergabung</h2>
@if ($masalah)
    <div class="alert alert-err" role="alert">{{ $masalah }}</div>
    <p class="hint" style="text-align:center;margin-top:.8rem"><a href="{{ route('web.company.choose') }}">Ke halaman perusahaan</a></p>
@else
    <p class="hint" style="margin:0 0 .8rem">Anda diundang bergabung ke <b>{{ $inv->perusahaan }}</b> sebagai <b>{{ $inv->role }}</b>. Undangan berlaku sampai {{ \Illuminate\Support\Carbon::parse($inv->kedaluwarsa_pada)->format('d/m/Y H:i') }}.</p>
    <form method="POST" action="{{ route('web.invitation.accept', ['token' => $token]) }}">
        @csrf
        @include('pages.partials._form_errors')
        <button type="submit" class="btn btn-brand" style="width:100%;justify-content:center">Terima undangan</button>
    </form>
@endif
@endsection
