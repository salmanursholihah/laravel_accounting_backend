@extends('layouts.app')
@section('title', 'Pemasok')
@section('content')
<div class="head">
    <h2>Daftar pemasok</h2>
    @if ($can['create'])
        <a href="{{ route('web.purchasing.suppliers.create') }}" class="btn btn-brand">+ Tambah</a>
    @endif
</div>

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.input name="q" label="Cari kode / nama" :value="$filters['q']" />
        <x-form.select name="aktif" label="Status" :options="['1' => 'Aktif', '0' => 'Nonaktif']" :value="$filters['aktif']" placeholder="Semua" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button></div>
</form>

<x-table>
    <x-slot:head>
        <tr><th>Kode</th><th>Nama</th><th>Kontak</th><th>No. rekening</th><th class="r">Utang</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($suppliers as $s)
        <tr>
            <td>{{ $s['kode'] }}</td>
            <td><b>{{ $s['nama'] }}</b></td>
            <td>{{ collect([$s['telepon'], $s['email']])->filter()->implode(' · ') ?: '—' }}</td>
            <td>{{ $s['no_rekening'] ?: '—' }}</td>
            <td class="r">{{ number_format((float) ($s['utang_berjalan'] ?? 0), 2, ',', '.') }}</td>
            <td><x-ui.badge :tone="$s['is_aktif'] ? 'ok' : 'off'">{{ $s['is_aktif'] ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
            <td class="r">
                @if ($can['update'])
                    <a href="{{ route('web.purchasing.suppliers.edit', $s['id']) }}" class="btn btn-sm">Ubah</a>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty">Belum ada pemasok.</td></tr>
    @endforelse
</x-table>

@if ($next)
    <p style="margin-top:1rem"><a class="btn" href="{{ route('web.purchasing.suppliers.index', array_filter(['q' => $filters['q'], 'aktif' => $filters['aktif'], 'after_id' => $next], fn ($v) => $v !== null && $v !== '')) }}">Berikutnya &rarr;</a></p>
@endif
@endsection
