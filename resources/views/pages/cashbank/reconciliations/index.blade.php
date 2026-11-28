@extends('layouts.app')
@section('title', 'Rekonsiliasi Bank')
@section('content')
@php
    $rp = fn ($v) => number_format((float) $v, 2, ',', '.');
    $label = ['berjalan' => 'Berjalan', 'selesai' => 'Selesai', 'dibuka_kembali' => 'Dibuka kembali'];
@endphp
<div class="head"><h2>Rekonsiliasi Bank</h2></div>

@if ($canCreate)
    <form method="POST" action="{{ route('web.cashbank.recon.store') }}" class="card" style="margin-bottom:1rem">
        @csrf
        @include('pages.partials._form_errors')
        <div class="grid2">
            <x-form.select name="bank_statement_id" label="Mulai dari rekening koran" :options="$open" :value="null" placeholder="— Pilih rekening koran —" />
        </div>
        <p class="hint">Hanya rekening koran yang belum punya sesi rekonsiliasi. Belum ada rekening koran? <a href="{{ route('web.cashbank.statements.create') }}">Impor dulu</a>.</p>
        <div class="actions"><button type="submit" class="btn btn-brand">Mulai rekonsiliasi</button></div>
    </form>
@endif

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2"><x-form.select name="status" label="Status" :options="$label" :value="$f['status'] ?? null" placeholder="Semua status" /></div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button><a href="{{ route('web.cashbank.recon.index') }}" class="btn">Atur ulang</a></div>
</form>

<x-table>
    <x-slot:head>
        <tr><th>Rekening</th><th>Periode</th><th class="r">Saldo koran</th><th class="r">Saldo buku</th><th class="r">Selisih</th><th class="r">Belum cocok</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $r)
        <tr>
            <td>{{ $banks[$r['bank_account_id']] ?? '—' }}</td>
            <td>{{ \Carbon\Carbon::parse($r['periode_mulai'])->format('d/m/Y') }} - {{ \Carbon\Carbon::parse($r['periode_selesai'])->format('d/m/Y') }}</td>
            <td class="r">{{ $rp($r['saldo_koran']) }}</td>
            <td class="r">{{ $rp($r['saldo_buku_disesuaikan']) }}</td>
            <td class="r">{{ $rp($r['selisih']) }}</td>
            <td class="r">{{ $r['baris_koran_belum_cocok'] }}</td>
            <td><x-ui.badge :tone="$r['status'] === 'selesai' ? 'ok' : 'off'">{{ $label[$r['status']] ?? $r['status'] }}</x-ui.badge></td>
            <td class="r"><a href="{{ route('web.cashbank.recon.show', $r['id']) }}" class="btn btn-sm">Buka</a></td>
        </tr>
    @empty
        <tr><td colspan="8" class="empty">Belum ada sesi rekonsiliasi.</td></tr>
    @endforelse
</x-table>
@if ($next)
    <div class="actions" style="margin-top:1rem"><a class="btn btn-sm" href="{{ request()->fullUrlWithQuery(['before_id' => $next]) }}">Berikutnya &raquo;</a></div>
@endif
@endsection
