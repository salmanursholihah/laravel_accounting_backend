@extends('layouts.app')
@section('title', 'Akses Grup')
@section('content')
<div class="head">
    <h2>Akses Grup</h2>
    @if ($canManage)<a href="{{ route('web.settings.access-groups.create') }}" class="btn btn-brand">Tambah role</a>@endif
</div>
<x-table>
    <x-slot:head>
        <tr><th>Role</th><th>Jenis</th><th class="r">Jumlah hak</th><th class="r">Pengguna</th><th class="r">Aksi</th></tr>
    </x-slot:head>
    @forelse ($roles as $r)
        <tr>
            <td><b>{{ $r['nama'] }}</b></td>
            <td>{{ $r['is_sistem'] ? 'Bawaan' : 'Kustom' }}</td>
            <td class="r">{{ $r['jumlah_hak'] }}</td>
            <td class="r">{{ $r['jumlah_pengguna'] }}</td>
            <td class="r">
                <a href="{{ route('web.settings.access-groups.edit', $r['id']) }}" class="btn btn-sm">{{ ($r['is_sistem'] || ! $canManage) ? 'Lihat' : 'Ubah' }}</a>
                @if ($canManage)
                    <a href="{{ route('web.settings.access-groups.create', ['salin' => $r['id']]) }}" class="btn btn-sm">Salin</a>
                    @unless ($r['is_sistem'])
                        <form method="POST" action="{{ route('web.settings.access-groups.destroy', $r['id']) }}" class="inline" onsubmit="return confirm('Hapus role ini?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-danger">Hapus</button>
                        </form>
                    @endunless
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="5" class="empty">Belum ada role.</td></tr>
    @endforelse
</x-table>
<p class="hint">Role bawaan tidak bisa diubah atau dihapus; gunakan Salin untuk membuat varian sendiri. Role yang masih dipakai pengguna tidak bisa dihapus.</p>
@endsection
