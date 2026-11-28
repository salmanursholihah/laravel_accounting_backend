@extends('layouts.app')
@section('title', 'Pelanggan')
@section('content')
<div class="head">
    <h2>Daftar pelanggan</h2>
    @if ($can['create'])
        <a href="{{ route('web.sales.customers.create') }}" class="btn btn-brand">+ Tambah</a>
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
        <tr><th>Kode</th><th>Nama</th><th>Kontak</th><th class="r">Limit kredit</th><th class="r">Piutang</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($customers as $c)
        <tr>
            <td>{{ $c['kode'] }}</td>
            <td><b>{{ $c['nama'] }}</b></td>
            <td>{{ collect([$c['telepon'], $c['email']])->filter()->implode(' · ') ?: '—' }}</td>
            <td class="r">{{ number_format((float) $c['limit_kredit'], 2, ',', '.') }}</td>
            <td class="r">{{ number_format((float) $c['piutang_berjalan'], 2, ',', '.') }}</td>
            <td><x-ui.badge :tone="$c['is_aktif'] ? 'ok' : 'off'">{{ $c['is_aktif'] ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
            <td class="r">
                @if ($can['update'])
                    <a href="{{ route('web.sales.customers.edit', $c['id']) }}" class="btn btn-sm">Ubah</a>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty">Belum ada pelanggan.</td></tr>
    @endforelse
</x-table>

@if ($next)
    <p style="margin-top:1rem"><a class="btn" href="{{ route('web.sales.customers.index', array_filter(['q' => $filters['q'], 'aktif' => $filters['aktif'], 'after_id' => $next], fn ($v) => $v !== null && $v !== '')) }}">Berikutnya &rarr;</a></p>
@endif
@endsection
