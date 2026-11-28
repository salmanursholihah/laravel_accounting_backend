@extends('layouts.app')
@section('title', 'Monitor Anggaran')
@section('content')
@php $rp = fn ($v) => number_format((float) $v, 2, ',', '.'); @endphp
<div class="head"><h2>Monitor Anggaran</h2></div>
<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.input name="tahun" label="Tahun" type="number" min="2000" max="2100" step="1" :value="$f['tahun']" />
        <x-form.select name="nama" label="Anggaran" :options="$namaOptions" :value="$f['nama']" placeholder="Semua anggaran" />
        <x-form.select name="dari" label="Dari bulan" :options="$bulan" :value="$f['dari']" />
        <x-form.select name="sampai" label="Sampai bulan" :options="$bulan" :value="$f['sampai']" />
    </div>
    <div class="actions"><button type="submit" class="btn btn-brand">Tampilkan</button><a href="{{ route('web.ledger.budget-monitor') }}" class="btn">Atur ulang</a></div>
</form>
<x-table>
    <x-slot:head>
        <tr><th>Akun</th><th class="r">Anggaran</th><th class="r">Realisasi</th><th class="r">Selisih</th><th class="r">Terpakai</th></tr>
    </x-slot:head>
    @forelse ($rows as $r)
        <tr>
            <td>{{ $r['kode'] }} - {{ $r['nama'] }}</td>
            <td class="r">{{ $rp($r['anggaran']) }}</td>
            <td class="r">{{ $rp($r['realisasi']) }}</td>
            <td class="r">{{ $rp($r['selisih']) }}</td>
            <td class="r">{{ $r['persen'] === null ? '—' : number_format($r['persen'], 2, ',', '.') . '%' }}</td>
        </tr>
    @empty
        <tr><td colspan="5" class="empty">Belum ada anggaran aktif untuk filter ini.</td></tr>
    @endforelse
</x-table>
<p class="hint">Realisasi dihitung dari semua jurnal pada bulan kalender yang dipilih. Selisih = anggaran - realisasi.</p>
@endsection
