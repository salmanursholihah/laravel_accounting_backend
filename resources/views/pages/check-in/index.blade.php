@extends('layouts.app')
@section('title', 'Check In')
@section('content')
<div class="head">
    <h2>Check In kunjungan</h2>
    @if ($can['create'])
        <a href="{{ route('web.sales.check-ins.create') }}" class="btn btn-brand">+ Catat check-in</a>
    @endif
</div>

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.select name="user_id" label="Petugas" :options="$petugas" :value="$filters['user_id'] ?? null" placeholder="Semua" />
        <x-form.select name="contact_id" label="Kontak" :options="$kontak" :value="$filters['contact_id'] ?? null" placeholder="Semua" />
        <x-form.input name="dari" label="Dari tanggal" type="date" :value="$filters['dari'] ?? null" />
        <x-form.input name="sampai" label="Sampai tanggal" type="date" :value="$filters['sampai'] ?? null" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button></div>
</form>

@if ($ringkas->isNotEmpty())
<x-table>
    <x-slot:head><tr><th>Petugas</th><th class="r">Jumlah check-in</th><th>Terakhir</th></tr></x-slot:head>
    @foreach ($ringkas as $r)
        <tr><td>{{ $r['petugas'] }}</td><td class="r">{{ $r['jumlah'] }}</td><td>{{ \Carbon\Carbon::parse($r['terakhir'])->format('d/m/Y H:i') }}</td></tr>
    @endforeach
</x-table>
<div style="height:1rem"></div>
@endif

<x-table>
    <x-slot:head><tr><th>Waktu</th><th>Petugas</th><th>Kontak</th><th>Aktivitas</th><th>Lokasi</th><th>Catatan</th></tr></x-slot:head>
    @forelse ($rows as $c)
        <tr>
            <td>{{ \Carbon\Carbon::parse($c->waktu)->format('d/m/Y H:i') }}</td>
            <td>{{ $c->petugas }}</td>
            <td>{{ $c->kontak ?: '—' }}</td>
            <td>{{ $c->aktivitas ?: '—' }}</td>
            <td>
                @if ($c->latitude !== null)
                    <a href="https://www.google.com/maps?q={{ $c->latitude }},{{ $c->longitude }}" target="_blank" rel="noopener">{{ rtrim(rtrim($c->latitude, '0'), '.') }}, {{ rtrim(rtrim($c->longitude, '0'), '.') }}</a>
                @else
                    —
                @endif
            </td>
            <td>{{ $c->catatan ?: '—' }}</td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty">Belum ada check-in.</td></tr>
    @endforelse
</x-table>
@endsection
