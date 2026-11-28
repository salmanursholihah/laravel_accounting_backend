@extends('layouts.app')
@section('title', 'Penyesuaian Harga/Diskon')
@section('content')
<div class="head">
    <h2>Penyesuaian Harga/Diskon</h2>
    @if ($can['create'])
        <a href="{{ route('web.sales.price-adjustments.create') }}" class="btn btn-brand">+ Tambah</a>
    @endif
</div>

<form method="GET" class="card" style="margin-bottom:1rem">
    <div class="grid2">
        <x-form.input name="q" label="Cari nama" :value="$filter['q'] ?? null" maxlength="50" />
        <x-form.select name="is_aktif" label="Status" :options="['1' => 'Aktif', '0' => 'Nonaktif']" :value="$filter['is_aktif'] ?? null" placeholder="Semua" />
    </div>
    <div class="actions"><button type="submit" class="btn">Terapkan</button></div>
</form>

<x-table>
    <x-slot:head>
        <tr><th>Nama</th><th>Berlaku untuk</th><th>Periode</th><th class="r">Baris</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $r)
        <tr>
            <td><b>{{ $r->nama }}</b></td>
            <td>{{ $scopes[$r->berlaku_untuk] ?? $r->berlaku_untuk }}</td>
            <td>{{ $r->tanggal_mulai ? $r->tanggal_mulai->format('d/m/Y') : 'sejak awal' }} s/d {{ $r->tanggal_selesai ? $r->tanggal_selesai->format('d/m/Y') : 'tanpa batas' }}</td>
            <td class="r">{{ $r->lines_count }}</td>
            <td><x-ui.badge :tone="$r->is_aktif ? 'ok' : 'off'">{{ $r->is_aktif ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
            <td class="r">
                @if ($can['update'])<a href="{{ route('web.sales.price-adjustments.edit', $r->id) }}" class="btn btn-sm">Ubah</a>@endif
                @if ($can['delete'])
                    <form method="POST" action="{{ route('web.sales.price-adjustments.destroy', $r->id) }}" class="inline" onsubmit="return confirm('Hapus penyesuaian ini beserta barisnya?')">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="6" class="empty">Belum ada data.</td></tr>
    @endforelse
</x-table>
@endsection
