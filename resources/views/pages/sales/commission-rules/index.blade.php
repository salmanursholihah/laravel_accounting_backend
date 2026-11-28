@extends('layouts.app')
@section('title', 'Komisi Penjual')
@section('content')
<div class="head">
    <h2>Aturan komisi penjual</h2>
    @if ($can['create'])
        <a href="{{ route($routeBase . '.create') }}" class="btn btn-brand">+ Tambah</a>
    @endif
</div>

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.select name="aktif" label="Status" :options="['1' => 'Aktif', '0' => 'Nonaktif']" :value="$filters['aktif']" placeholder="Semua" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button></div>
</form>

<x-table>
    <x-slot:head>
        <tr><th>Nama</th><th>Penjual</th><th>Dasar</th><th>Saat</th><th class="r">Persen</th><th>Berlaku</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $r)
        <tr>
            <td><b>{{ $r->nama }}</b></td>
            <td>{{ $r->salesperson_id ? ($penjual[$r->salesperson_id] ?? '—') : 'Semua penjual' }}</td>
            <td>{{ strtoupper($r->dasar) }}</td>
            <td>{{ $r->saat === 'lunas' ? 'Saat lunas' : 'Saat posting' }}</td>
            <td class="r">{{ rtrim(rtrim(number_format((float) $r->persen, 6, ',', '.'), '0'), ',') }}%</td>
            <td>{{ $r->berlaku_dari?->format('d/m/Y') ?? '—' }} s/d {{ $r->berlaku_sampai?->format('d/m/Y') ?? '—' }}</td>
            <td><x-ui.badge :tone="$r->is_aktif ? 'ok' : 'off'">{{ $r->is_aktif ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
            <td class="r">
                @if ($can['update'])
                    <a href="{{ route($routeBase . '.edit', $r->id) }}" class="btn btn-sm">Ubah</a>
                @endif
                @if ($can['delete'] && $r->is_aktif)
                    <form method="POST" action="{{ route($routeBase . '.destroy', $r->id) }}" class="inline" onsubmit="return confirm('Nonaktifkan aturan ini? Data tidak dihapus.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger">Nonaktifkan</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="8" class="empty">Belum ada aturan komisi.</td></tr>
    @endforelse
</x-table>
@endsection
