@extends('layouts.app')
@section('title', 'SmartLink e-Banking')
@section('content')
<div class="head"><h2>SmartLink e-Banking</h2></div>
<div class="card">
    <p><x-ui.badge tone="info">Segera</x-ui.badge></p>
    <p style="margin-top:.6rem">Sinkronisasi mutasi rekening otomatis dari bank belum diaktifkan. Sementara itu, gunakan <a href="{{ route('web.cashbank.statements.index') }}">Rekening Koran</a> (impor CSV) lalu <a href="{{ route('web.cashbank.recon.index') }}">Rekonsiliasi Bank</a>.</p>
    <p class="hint" style="margin-top:.6rem">Integrasi ini bergantung pada penyedia bank dan kredensial per perusahaan, sehingga dikerjakan di fase integrasi.</p>
</div>
@endsection
