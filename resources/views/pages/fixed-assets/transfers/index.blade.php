@extends('layouts.app')
@section('title', 'Pindah Aset')
@section('content')
<div class="head"><h2>Pindah Aset</h2></div>

@if ($canMove)
    <form method="POST" action="{{ route('web.fixed-assets.transfers.store') }}" class="card" style="margin-bottom:1rem">
        @csrf
        @include('pages.partials._form_errors')
        <div class="grid2">
            <x-form.select name="asset_id" label="Aset" :options="$movable" :value="null" placeholder="— Pilih aset —" />
            <x-form.select name="lokasi_tujuan_id" label="Lokasi tujuan" :options="$targets" :value="null" placeholder="— Pilih lokasi —" />
            <x-form.input name="tanggal" label="Tanggal pindah" type="date" :value="now()->toDateString()" />
            <x-form.input name="keterangan" label="Keterangan" :value="null" maxlength="500" />
        </div>
        <p class="hint">Hanya aset aktif yang bisa dipindah. Pindah aset tidak membuat jurnal.</p>
        <div class="actions"><button type="submit" class="btn btn-brand">Pindahkan</button></div>
    </form>
@endif

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.select name="asset_id" label="Riwayat aset" :options="$assetNames" :value="$f['asset_id'] ?? null" placeholder="Semua aset" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button><a href="{{ route('web.fixed-assets.transfers.index') }}" class="btn">Atur ulang</a></div>
</form>

<x-table>
    <x-slot:head>
        <tr><th>Tanggal</th><th>Aset</th><th>Dari</th><th>Ke</th><th>Keterangan</th></tr>
    </x-slot:head>
    @forelse ($rows as $r)
        <tr>
            <td>{{ \Carbon\Carbon::parse($r['tanggal'])->format('d/m/Y') }}</td>
            <td>{{ $assetNames[$r['asset_id']] ?? ('#' . $r['asset_id']) }}</td>
            <td>{{ $r['lokasi_asal_id'] ? ($locName[$r['lokasi_asal_id']] ?? '—') : 'Tanpa lokasi' }}</td>
            <td>{{ $locName[$r['lokasi_tujuan_id']] ?? '—' }}</td>
            <td>{{ $r['keterangan'] ?: '—' }}</td>
        </tr>
    @empty
        <tr><td colspan="5" class="empty">Belum ada riwayat pindah.</td></tr>
    @endforelse
</x-table>
@if ($next)
    <div class="actions" style="margin-top:1rem"><a class="btn btn-sm" href="{{ request()->fullUrlWithQuery(['before_id' => $next]) }}">Berikutnya &raquo;</a></div>
@endif
@endsection
