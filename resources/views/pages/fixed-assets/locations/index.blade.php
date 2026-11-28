@extends('layouts.app')
@section('title', 'Lokasi Aset')
@section('content')
<div class="head">
    <h2>Lokasi aset tetap</h2>
    @if ($can['create'])<a href="{{ route('web.fixed-assets.locations.create') }}" class="btn btn-brand">+ Tambah</a>@endif
</div>
<x-table>
    <x-slot:head>
        <tr><th>Kode</th><th>Lokasi</th><th>Status</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($rows as $l)
        <tr>
            <td>{{ $l['kode'] }}</td>
            <td><b>{{ $l['path'] }}</b></td>
            <td><x-ui.badge :tone="$l['is_aktif'] ? 'ok' : 'off'">{{ $l['is_aktif'] ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></td>
            <td class="r">
                @if ($can['update'])<a href="{{ route('web.fixed-assets.locations.edit', $l['id']) }}" class="btn btn-sm">Ubah</a>@endif
                @if ($can['delete'])
                    <form method="POST" action="{{ route('web.fixed-assets.locations.destroy', $l['id']) }}" class="inline" onsubmit="return confirm('Hapus lokasi ini?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="4" class="empty">Belum ada lokasi aset.</td></tr>
    @endforelse
</x-table>
<p class="hint">Lokasi yang punya sub-lokasi, aset, atau riwayat pindah tidak bisa dihapus; nonaktifkan saja. Lokasi yang masih berisi aset aktif tidak bisa dinonaktifkan.</p>
@endsection
