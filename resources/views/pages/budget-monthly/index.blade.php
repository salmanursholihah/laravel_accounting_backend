@extends('layouts.app')
@section('title', 'RAB Bulanan')
@section('content')
@include('pages.approvals._style')
@php
    $rp = fn ($v) => \App\Support\Web\Fmt::rp($v);
    $tgl = fn ($v) => \App\Support\Web\Fmt::tgl($v?->toDateString());
    $kosong = [
        'menunggu' => 'Tidak ada RAB Bulanan yang menunggu persetujuan Anda.',
        'diajukan' => 'Anda belum menyusun atau mengajukan RAB Bulanan.',
        'semua' => 'Belum ada RAB Bulanan.',
    ];
@endphp
<div class="head">
    <h2>RAB Bulanan</h2>
    @if ($can['create'])
        <a href="{{ route('web.ledger.budget-monthly.create') }}" class="btn btn-brand">+ Susun RAB Bulanan</a>
    @endif
</div>
@if ($galat)<div class="alert alert-err" role="alert">{{ $galat }}</div>@endif
<nav class="ap-tabs" aria-label="Pilih daftar">
    @foreach ($tabs as $k => $l)
        <a href="{{ route('web.ledger.budget-monthly.index', ['tab' => $k]) }}" @if ($k === $tab) aria-current="page" @endif>{{ $l }}@if ($k === 'menunggu' && $menunggu > 0)<span class="ap-n" aria-label="{{ $menunggu }} menunggu">{{ $menunggu > 99 ? '99+' : $menunggu }}</span>@endif</a>
    @endforeach
</nav>

@if ($rows->isEmpty())
    <div class="card"><p class="empty">{{ $kosong[$tab] }}</p></div>
@else
    <x-table>
        <x-slot:head><tr><th>Nomor</th><th>Divisi</th><th>Bulan</th><th class="r">Total</th><th>Dibuat oleh</th><th>Status</th><th class="r">Aksi</th></tr></x-slot:head>
        @foreach ($rows as $r)
            @php [$tone, $label] = $status[$r->status] ?? ['off', $r->status]; $dv = $divisi->get($r->division_id); @endphp
            <tr>
                <td>{{ $r->nomor ?? 'Draft' }}</td>
                <td><b>{{ $dv ? $dv->nama : '—' }}</b>@if ($r->diajukan_pada)<span class="ap-sub">Diajukan {{ $tgl($r->diajukan_pada) }}</span>@endif</td>
                <td>{{ $bulan[$r->bulan] ?? $r->bulan }} {{ $r->tahun }}</td>
                <td class="r">{{ $rp($r->total) }}</td>
                <td>{{ $nama[$r->created_by] ?? '—' }}</td>
                <td><x-ui.badge :tone="$tone">{{ $label }}</x-ui.badge></td>
                <td class="r"><a class="btn btn-sm" href="{{ route('web.ledger.budget-requests.show', $r->id) }}">Buka</a></td>
            </tr>
        @endforeach
    </x-table>
    @if ($berikutnya)
        <p style="margin-top:.8rem"><a class="btn btn-sm" href="{{ route('web.ledger.budget-monthly.index', ['tab' => $tab, 'sebelum' => $berikutnya]) }}">Muat yang lebih lama</a></p>
    @endif
@endif
@endsection
