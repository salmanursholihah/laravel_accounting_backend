@extends('layouts.app')
@section('title', 'Target Penjualan')
@section('content')
<div class="head">
    <h2>Target penjualan</h2>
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
        <tr><th>Nama</th><th>Penjual</th><th>Periode</th><th>Dasar</th><th class="r">Target</th><th class="r">Realisasi</th><th class="r">Capaian</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $t)
        @php $c = $capaian[$t->id] ?? null; @endphp
        <tr>
            <td><b>{{ $t->nama }}</b></td>
            <td>{{ $t->salesperson_id ? ($penjual[$t->salesperson_id] ?? '—') : 'Semua penjual' }}</td>
            <td>{{ $t->periode_awal->format('d/m/Y') }} s/d {{ $t->periode_akhir->format('d/m/Y') }}</td>
            <td>{{ strtoupper($t->dasar) }}</td>
            <td class="r">{{ number_format((float) $t->nilai_target, 2, ',', '.') }}</td>
            <td class="r">{{ $c ? number_format((float) $c['realisasi'], 2, ',', '.') : '—' }}</td>
            <td class="r">{{ $c ? number_format((float) $c['persen'], 2, ',', '.') . '% · ' . $c['status'] : '—' }}</td>
            <td><x-ui.badge :tone="$t->is_aktif ? 'ok' : 'off'">{{ $t->is_aktif ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
            <td class="r">
                @if ($can['update'])
                    <a href="{{ route($routeBase . '.edit', $t->id) }}" class="btn btn-sm">Ubah</a>
                @endif
                @if ($can['delete'] && $t->is_aktif)
                    <form method="POST" action="{{ route($routeBase . '.destroy', $t->id) }}" class="inline" onsubmit="return confirm('Nonaktifkan target ini? Data tidak dihapus.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger">Nonaktifkan</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="9" class="empty">Belum ada target penjualan.</td></tr>
    @endforelse
</x-table>
@endsection
