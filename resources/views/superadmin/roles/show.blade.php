@extends('superadmin.layout')
@section('title', 'Role ' . $d['nama'])
@section('content')
@php $L = fn ($k) => \App\Services\SuperAdmin\RoleOverviewService::label($k); $lv = \App\Services\SuperAdmin\RoleOverviewService::LEVEL; @endphp
<p><a href="{{ route('sa.roles.index') }}">&larr; Semua role</a></p>
<div class="grid4">
    <div class="card kpi"><small>Keanggotaan aktif (semua perusahaan)</small><b>{{ number_format($d['pengguna'], 0, ',', '.') }}</b></div>
    <div class="card kpi"><small>Posting dokumen</small><b>{{ $d['hanya_miliknya'] ? 'Hanya miliknya' : 'Semua dokumen' }}</b></div>
</div>
<p class="hint">Penuh = semua aksi; Kelola = lihat, tambah, ubah, hapus draf, cetak, posting; Lihat = lihat, cetak, ekspor.</p>
@forelse ($d['modules'] as $module => $items)
    <div class="card" style="padding:1rem;margin-bottom:.8rem">
        <b>{{ $L($module) }}</b>
        <p style="margin:.4rem 0 0">@foreach ($items as $i){{ $L($i['fitur']) }} <small>({{ $lv[$i['level']] ?? $i['level'] }})</small>@if (! $loop->last) · @endif @endforeach</p>
    </div>
@empty
    <p class="na">Role ini tidak punya izin modul.</p>
@endforelse
<h3>Hak khusus</h3>
@if (count($d['khusus']))
    <p>@foreach ($d['khusus'] as $k){{ $L($k['kode']) }}@if ($k['batas'] !== null) <small>(batas {{ $k['batas'] }})</small>@endif @if (! $loop->last) · @endif @endforeach</p>
@else
    <p class="na">Tidak ada.</p>
@endif
@endsection
